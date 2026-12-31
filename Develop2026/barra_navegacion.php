<?php
// Barra de navegación superior - Común para todo el sistema
include("variables_globales.php");
include("funciones.php");
include("valida_sesion.php");
$permiso[] = NULL;
consulta_permisos($_SESSION['s_codigo'],$permiso);
// #093: PERMISOS POR CONSOLA Y LIMPIEZA DEL MENU.
// Cada consola nueva tiene su propio permiso, el mismo que la hoja comprueba al
// entrar (verifica_permisos_url). Antes casi todas se abrian con el 35:
//   Correos / Facturas          59  (antes 35)
//   Consolidados                60  (antes 35)
//   Clientes y Mapa de clientes 61  (antes 35)
//   Tipo Cobro y Proveedores    62  (antes 5)
//   Nombres de fincas           63  (antes 35)
//   Tipo Productos              64  (antes 35)
// Lo que salio del menu quedo en su lugar, dentro de comentarios de PHP (no
// sale al navegador). Los archivos de esas hojas no se borraron ni se tocaron.
// Para volver atras: restaurar este archivo desde respaldos_093.
?>
<nav class="navigation-bar dark">
	<div class="navigation-bar-content container">
		<a href="home.php" class="element"><span class="icon-home"></span> DivaSOFT <sup>1.0</sup></a>
        	<span class="element-divider"></span>
            	<a class="pull-menu" href="#"></a>
                	<ul class="element-menu">
                    	<li>
                        <a class="dropdown-toggle" href="#">Procesos</a>
                            <ul class="dropdown-menu dark" data-role="dropdown">
<?php /* #093: sale del menu.
                                <li <?php echo $permiso[35];?>><a href="consola_importar_facturas.php">Importar facturas</a></li> 
*/ ?>
                               	<li <?php echo $permiso[59];?>><a href="consola_gestion_correos_facturas.php">Correos / Facturas</a></li>
                               	<li <?php echo $permiso[60];?>><a href="consola_consolidado.php">Consolidados</a></li>
<?php /* #093: salen del menu.
                               	<li <?php echo $permiso[35];?>><a href="proceso_pedidos.php">Pedidos</a></li>
                               	<li <?php echo $permiso[44];?>><a href="proceso_awbs.php">Ingreso de AWBs</a></li>
                               	<li <?php echo $permiso[45];?>><a href="proceso_creditos_clientes.php">Aplicación de créditos</a></li>    
                               	<li <?php echo $permiso[46];?>><a href="#">Control de Calidad</a></li>                                  
*/ ?>
                                <li><a href="#"class="dropdown-toggle">Balances</a>
                                    <ul class="dropdown-menu dark" data-role="dropdown">
                                    <li <?php echo $permiso[47];?>><a href="consola_balances_dsft.php?pestana=FINCAS">Fincas</a></li>
<?php /* #093: sale del menu.
                                    <li <?php echo $permiso[48];?>><a href="#">Agencias</a></li>
*/ ?>
                                    <li <?php echo $permiso[49];?>><a href="consola_balances_dsft.php?pestana=CLIENTES">Clientes</a></li>
                                    <li <?php echo $permiso[58];?>><a href="consola_balances_dsft.php?pestana=COMISIONISTAS">Comisionistas</a></li>
                                    </ul>
                                </li>        
                               	<li <?php echo $permiso[36];?>><a href="proceso_pagos_ingreso.php?hola=1">Pagos</a></li>                               
<?php /* #093: salen del menu el bloque Estadisticas, las entradas Procesos 1.3,
         Procesos 1.5 y Proceso 1.6, y las dos lineas divisorias que las separaban.
                               	<li>
                                    <a href="#" class="dropdown-toggle">Estadísticas</a>
                                    <ul class="dropdown-menu dark" data-role="dropdown">
                                    <li><a href="#">Estadistica 100</a></li>
                                    <li><a href="#">Estadistica 2</a></li>
                                    <div class="divider"></div>
                                    <li><a href="#">Estadistica 3</a></li>
                                    <li><a href="#">Estadistica 4</a></li>
                                    </ul>
                               	</li>
                               	<li class="divider"></li>
                               	<li><a href="#">Procesos 1.3</a></li>
                               	<li class="disabled"><a href="#">Procesos 1.5</a></li>
                               	<li class="divider"></li>
                               	<li><a href="#">Proceso 1.6</a></li>
*/ ?>
                            </ul>
                        </li>
<?php /* #093: sale el menu Utilidades completo (Promociones WEB y Edicion Imagenes).
                        <li>
                            <a class="dropdown-toggle"  href="#">Utilidades</a>
                            <ul class="dropdown-menu dark" data-role="dropdown">
                            	<li>
                                    <a href="#" class="dropdown-toggle">Promociones</a>
                                    <ul class="dropdown-menu dark" data-role="dropdown">
                                        <li <?php echo $permiso[39];?>><a href="utilidad_promociones.php">Promociones WEB</a></li>
                                    </ul>
                                </li>
                            	<li>
                                    <a href="#" class="dropdown-toggle">Imágenes</a>
                                    <ul class="dropdown-menu dark" data-role="dropdown">
                                        <li <?php echo $permiso[40];?>><a href="utilidad_imagenes.php">Edición Imágenes</a></li>                                     
                                    </ul>
                                </li>
                            </ul>
                        </li>
*/ ?>    
                        <li>
                            <a class="dropdown-toggle"  href="#">Consolas</a>
                            <ul class="dropdown-menu dark" data-role="dropdown"> 
                            	<li>
                                    <a href="#" class="dropdown-toggle">Clientes</a>
                                    <ul class="dropdown-menu dark" data-role="dropdown">
                                        <!-- <li <?php echo $permiso[14];?>><a href="consola_clientes.php">Clientes</a></li> -->
                                        <li <?php echo $permiso[61];?>><a href="consola_clientes_dsft.php">Clientes</a></li>
                                        <li <?php echo $permiso[30];?>><a href="consola_marcaciones.php">Marcaciones</a></li>
                                        <li <?php echo $permiso[30];?>><a href="consola_trucks.php">Trucks</a></li>
                                        <li <?php echo $permiso[61];?>><a href="consola_mapa_clientes.php">Mapa de clientes</a></li>
                                        <li <?php echo $permiso[8];?>><a href="consola_paises.php">Países</a></li>
                                        <!-- <li <?php echo $permiso[9];?>><a href="consola_ciudad.php">Ciudades</a></li> -->
                                    </ul>
                                </li>
                            	<li>
                                    <a href="#" class="dropdown-toggle">Productos</a>
                                    <ul class="dropdown-menu dark" data-role="dropdown">
                                        <li <?php echo $permiso[64];?>><a href="consola_tipo_producto.php">Tipo Productos</a></li>
                                        <li <?php echo $permiso[33];?>><a href="consola_productos_quick.php">Productos</a></li>
                                        <li <?php echo $permiso[11];?>><a href="consola_productos.php">Productos Web</a></li>
                                        <li <?php echo $permiso[10];?>><a href="consola_categoria_productos.php">Categorías</a></li>
                                        <li <?php echo $permiso[27];?>><a href="consola_categorias_facturacion.php">Categ. Facturación</a></li>                                        
                                    </ul>
                                </li>   
                                <li> 
                                    <a class="dropdown-toggle" href="#">Proveedores</a>
                                    <ul class="dropdown-menu dark" data-role="dropdown"> 
                                        <li <?php echo $permiso[62];?>><a href="consola_tipo_cobro.php">Tipo Cobro</a></li>
                                        <li <?php echo $permiso[62];?>><a href="consola_proveedores_dsft.php">Proveedores</a></li>
                                        <li <?php echo $permiso[5];?>><a href="consola_proveedores.php">Proveedores (anterior)</a></li>
                                        <li <?php echo $permiso[63];?>><a href="consola_fincas_nombres.php">Nombres de fincas</a></li>
                                        <li <?php echo $permiso[6];?>><a href="consola_tipo_proveedores.php">Tipo de proveedor</a></li>
                                        <li <?php echo $permiso[7];?>><a href="consola_bancos.php">Bancos</a></li>
                                        <li <?php echo $permiso[12];?>><a href="consola_paises.php">Países</a></li>
                                        <li <?php echo $permiso[13];?>><a href="consola_ciudad.php">Ciudades</a></li>                                        
                                    </ul>
                                </li>
                            </ul>
                        </li>
                    </ul>
                    <div class="no-tablet-portrait">
                        <div class="element place-right">
                            <a class="dropdown-toggle" href="#">
                                <span class="icon-cog"></span>
                            </a>
                            <ul class="dropdown-menu place-right " data-role="dropdown">
                                <li>
                                    <a href="#" class="dropdown-toggle">Usuarios</a>
                                    <ul class="dropdown-menu place-left drop-left" data-role="dropdown">
                                        <li <?php echo $permiso[4];?>><a href="consola_permisos_usuarios.php">Permisos de usuario</a></li>
                                        <li <?php echo $permiso[3];?>><a href="consola_usuarios.php">Usuarios / Perfiles</a></li>
                                        <li <?php echo $permiso[2];?>><a href="consola_permisos.php">Permisos</a></li>
                                    </ul>
                                </li>                                   
<?php
// #105 (parte 3): Usuarios conectados. Solo se ve con el permiso 65 (el mismo de
// la hoja). Sin ese permiso, o si el 65 no existe en la tabla, no sale.
if(isset($permiso[65]) && strpos((string)$permiso[65], "disabled") === false)
    {
?>
                                <li><a href="consola_usuarios_conectados.php">Usuarios conectados</a></li>
<?php
    }
// #106: Configuracion (interruptores, parametros y adjuntos). Solo se ve con el
// permiso 66 (el mismo de la hoja). Sin ese permiso, o si el 66 no existe en
// la tabla, no sale.
if(isset($permiso[66]) && strpos((string)$permiso[66], "disabled") === false)
    {
?>
                                <li><a href="consola_configuracion_dsft.php">Configuración</a></li>
<?php
    }
?>
                                <li><a href="salir.php">Salir </a></li>                         
                            </ul>
                        </div>
                        <span class="element-divider place-right"></span>
                        <button class="element image-button image-left place-right"><?php echo $_SESSION['s_usuario'];?>
                        </button>
                    </div>
        </div>        
    </nav>
<!-- ===================================================================== -->
<!-- SESIONES WEB (#105, parte 3): renueva la sesion y avisa si se cerro     -->
<!-- mantiene_sesion.php al abrir la pantalla, cada VALOR2 minutos del       -->
<!-- parametro 12 y al tocar Salir. Usuarios conectados y dar de baja:       -->
<!-- consola_usuarios_conectados.php. JavaScript simple (sin jQuery): igual  -->
<!-- con css.php y con css_v4.php y no prende el reloj de espera.            -->
<!-- UN SOLO AVISO: el de "Sesion expirada" de js_sesion_dsft.js (401 de     -->
<!-- cualquier llamada AJAX) pasa a ser este mismo "Sesion cerrada".         -->
<!-- PARA APAGARLO RAPIDO: comentar la llamada inicia_sesion_web(); del      -->
<!-- final del bloque.                                                       -->
<!-- ===================================================================== -->
<style>
    #id_aviso_sesion_web {position: fixed; top: 0; left: 0; width: 100%; height: 100%; z-index: 2147483000; background-color: rgba(0, 0, 0, 0.55); display: flex; align-items: center; justify-content: center;}
    #id_aviso_sesion_web .caja_aviso_sesion_web {background-color: #ffffff; border-top: 4px solid #88010e; width: 400px; max-width: 90%; padding: 20px 24px 18px 24px; box-shadow: 0 6px 24px rgba(0, 0, 0, 0.35); font-family: 'Segoe UI', Arial, Helvetica, sans-serif; color: #333333; text-align: left;}
    /* La fuente va en cada elemento: metro-bootstrap fija la suya en los div, y con ella la negrita no se ve */
    #id_aviso_sesion_web div, #id_aviso_sesion_web button {font-family: 'Segoe UI', Arial, Helvetica, sans-serif;}
    #id_aviso_sesion_web .titulo_aviso_sesion_web {font-size: 18px; font-weight: bold; color: #88010e; margin-bottom: 10px;}
    #id_aviso_sesion_web .texto_aviso_sesion_web {font-size: 14px; line-height: 1.45; margin-bottom: 8px;}
    #id_aviso_sesion_web .motivo_aviso_sesion_web {font-size: 13px; background-color: #f7f7f7; border-left: 3px solid #88010e; padding: 6px 10px; margin: 6px 0 10px 0; word-wrap: break-word;}
    #id_aviso_sesion_web .nota_aviso_sesion_web {font-size: 12px; color: #777777; margin-bottom: 16px;}
    #id_aviso_sesion_web .boton_aviso_sesion_web {display: inline-block; background-color: #88010e; color: #ffffff; border: none; padding: 8px 22px; font-family: 'Segoe UI', Arial, Helvetica, sans-serif; font-size: 14px; font-weight: bold; cursor: pointer;}
</style>
<script type="text/javascript">
function senal_sesion_web(salida, al_terminar)
    {
    // salida = 1 cuando el usuario toca Salir (la fila queda como CERRO SESION)
    if(global_sesion_web_terminada == 1)
        return;
    if(salida == 0 && global_sesion_web_enviando == 1)
        return;
    var actividad = global_sesion_web_actividad;
    global_sesion_web_actividad = 0;
    var pantalla = window.location.pathname.split("/").pop();
    var url = "mantiene_sesion.php?actividad=" + actividad + "&salida=" + salida + "&pantalla=" + encodeURIComponent(pantalla) + "&r=" + new Date().getTime();
    var peticion = new XMLHttpRequest();
    peticion.open("GET", url, true);
    peticion.timeout = 20000;
    peticion.onreadystatechange = function()
        {
        if(peticion.readyState != 4)
            return;
        if(salida == 0)
            global_sesion_web_enviando = 0;
        if(peticion.status == 401)
            {
            // Al tocar Salir con la sesion ya cerrada se va directo al login (sin el aviso)
            if(salida == 1 && typeof al_terminar == "function")
                {
                al_terminar(401);
                return;
                }
            muestra_aviso_sesion_web(peticion.responseText);
            return;
            }
        if(peticion.status == 200)
            {
            var respuesta = String(peticion.responseText);
            if(respuesta.substring(0, 3) == "OK:")
                {
                var segundos = parseInt(respuesta.substring(3), 10);
                if(segundos >= 30 && segundos <= 1800)
                    global_sesion_web_segundos = segundos;
                // Aviso para la pantalla (consola_usuarios_conectados.php lo usa al abrir)
                if(salida == 0)
                    {
                    var evento_renovada = document.createEvent("Event");
                    evento_renovada.initEvent("sesion_web_renovada", true, true);
                    document.dispatchEvent(evento_renovada);
                    }
                }
            }
        else
            {
            // Sin red o el servidor no respondio: no se avisa nada y la actividad se manda en la siguiente
            if(actividad == 1)
                global_sesion_web_actividad = 1;
            }
        if(typeof al_terminar == "function")
            al_terminar(peticion.status);
        if(salida == 0)
            programa_senal_sesion_web();
        };
    if(salida == 0)
        global_sesion_web_enviando = 1;
    peticion.send(null);
    }

function programa_senal_sesion_web()
    {
    clearTimeout(global_sesion_web_temporizador);
    if(global_sesion_web_terminada == 1)
        return;
    global_sesion_web_temporizador = setTimeout(function()
        {
        senal_sesion_web(0, null);
        }, global_sesion_web_segundos * 1000);
    }

function marca_actividad_sesion_web()
    {
    global_sesion_web_actividad = 1;
    }

function salir_sesion_web(evento)
    {
    // Antes de ir a salir.php se marca la fila como CERRO SESION (maximo 1.5 segundos de espera)
    if(global_sesion_web_terminada == 1)
        return true;
    if(evento && evento.preventDefault)
        evento.preventDefault();
    var destino = this.getAttribute("href");
    var ya_salio = 0;
    var ir_a_salir = function(estado)
        {
        if(ya_salio == 1)
            return;
        ya_salio = 1;
        if(estado == 401)
            window.location.href = "login.php";
        else
            window.location.href = destino;
        };
    setTimeout(ir_a_salir, 1500);
    senal_sesion_web(1, ir_a_salir);
    return false;
    }

function muestra_aviso_sesion_web(respuesta)
    {
    // Aviso que tapa la pantalla: la sesion ya no existe en el servidor
    global_sesion_web_terminada = 1;
    clearTimeout(global_sesion_web_temporizador);
    if(document.getElementById("id_aviso_sesion_web"))
        return;
    respuesta = String(respuesta);
    var motivo = "";
    var texto = "Su sesión terminó.";
    if(respuesta.indexOf("ERROR: BAJA") == 0)
        {
        texto = "Un administrador cerró su sesión.";
        if(respuesta.indexOf("|") > -1)
            motivo = respuesta.substring(respuesta.indexOf("|") + 1);
        }
    if(respuesta.indexOf("ERROR: INACTIVIDAD") == 0)
        {
        var horas = "";
        if(respuesta.indexOf("|") > -1)
            horas = respuesta.substring(respuesta.indexOf("|") + 1);
        texto = "Su sesión se cerró porque estuvo más de " + horas + (horas == "1" ? " hora" : " horas") + " sin actividad.";
        }
    var aviso = document.createElement("div");
    aviso.id = "id_aviso_sesion_web";
    var caja = document.createElement("div");
    caja.className = "caja_aviso_sesion_web";
    var titulo = document.createElement("div");
    titulo.className = "titulo_aviso_sesion_web";
    titulo.appendChild(document.createTextNode("Sesión cerrada"));
    caja.appendChild(titulo);
    var parrafo = document.createElement("div");
    parrafo.className = "texto_aviso_sesion_web";
    parrafo.appendChild(document.createTextNode(texto));
    caja.appendChild(parrafo);
    if(motivo != "")
        {
        var caja_motivo = document.createElement("div");
        caja_motivo.className = "motivo_aviso_sesion_web";
        caja_motivo.appendChild(document.createTextNode("Motivo: " + motivo));
        caja.appendChild(caja_motivo);
        }
    var nota = document.createElement("div");
    nota.className = "nota_aviso_sesion_web";
    nota.appendChild(document.createTextNode("Lo que no alcanzó a grabar no quedó guardado. Vuelva a ingresar al sistema."));
    caja.appendChild(nota);
    var boton = document.createElement("button");
    boton.type = "button";
    boton.id = "id_boton_aviso_sesion_web";
    boton.className = "boton_aviso_sesion_web";
    boton.appendChild(document.createTextNode("Ingresar"));
    boton.onclick = function()
        {
        window.location.href = "login.php";
        };
    caja.appendChild(boton);
    aviso.appendChild(caja);
    document.body.appendChild(aviso);
    boton.focus();
    }

function vigila_ajax_sesion_web()
    {
    // Si una llamada a funciones_ajax.php responde 401 (la sesion ya no existe) se muestra el mismo aviso
    // que con la renovacion. Sirve para jQuery 2, jQuery 4 y las llamadas propias (loadXMLDoc, XMLHttpRequest).
    // En DivaSOFT el 401 de funciones_ajax.php siempre es "sin sesion" (sesion_requerida_dsft.php) y su texto
    // empieza con "Sesion expirada" (con tilde); tambien se acepta el "ERROR: SESION" de la guia.
    if(typeof XMLHttpRequest == "undefined" || XMLHttpRequest.prototype.sesion_web_vigilado == 1)
        return;
    XMLHttpRequest.prototype.sesion_web_vigilado = 1;
    var abrir_original = XMLHttpRequest.prototype.open;
    var enviar_original = XMLHttpRequest.prototype.send;
    var revisa_respuesta = function(peticion)
        {
        // #110 (parte B): 403 del despachador ("No tiene permiso para esta accion."): se
        // muestra el aviso y se quita el "cargando", para que la pantalla no quede colgada
        if(peticion.readyState == 4 && peticion.status == 403)
            {
            muestra_aviso_permiso_web(peticion);
            return;
            }
        if(peticion.readyState != 4 || peticion.status != 401)
            return;
        var texto = "";
        try
            {
            texto = String(peticion.responseText);
            }
        catch(error)
            {
            // Respuestas que no son texto (por ejemplo un PDF pedido como blob): el 401 alcanza
            texto = "Sesión expirada";
            }
        if(texto.indexOf("ERROR: SESION") == 0 || texto.indexOf("Sesión expirada") == 0)
            muestra_aviso_sesion_web("ERROR: SESION");
        };
    XMLHttpRequest.prototype.open = function(metodo, url)
        {
        this.url_sesion_web = String(url);
        return abrir_original.apply(this, arguments);
        };
    XMLHttpRequest.prototype.send = function()
        {
        var peticion = this;
        if(String(peticion.url_sesion_web).indexOf("funciones_ajax.php") > -1)
            {
            peticion.addEventListener("readystatechange", function()
                {
                revisa_respuesta(peticion);
                }, false);
            }
        var resultado = enviar_original.apply(this, arguments);
        // Llamadas sincronas: la respuesta ya llego al volver de send
        if(String(peticion.url_sesion_web).indexOf("funciones_ajax.php") > -1)
            revisa_respuesta(peticion);
        return resultado;
        };
    }

// #110 (parte B): una funcion del servidor respondio 403 porque el usuario no tiene el
// permiso de ninguna de las consolas que la usan. Se quita el "cargando" (#id_espera tapa
// toda la pantalla) y se muestra el texto que mando el servidor, con el messageBox de la
// consola o, si no tiene, con un aviso propio. Una vez por pedido y, como mucho, cada 3
// segundos (los sondeos de progreso no lo abren en bucle).
var global_aviso_permiso_web_momento = 0;
function muestra_aviso_permiso_web(peticion)
    {
    if(peticion.aviso_permiso_web == 1)
        return;
    peticion.aviso_permiso_web = 1;
    var texto = "No tiene permiso para esta acción.";
    try
        {
        var recibido = String(peticion.responseText);
        if(recibido.indexOf("No tiene permiso") == 0 && recibido.length < 200)
            texto = recibido;
        }
    catch(error)
        {
        texto = "No tiene permiso para esta acción.";
        }
    var ahora = new Date().getTime();
    var repetido = (ahora - global_aviso_permiso_web_momento < 3000) ? 1 : 0;
    global_aviso_permiso_web_momento = ahora;
    // Despues de lo que haga la propia consola con el error
    window.setTimeout(function()
        {
        var espera = document.getElementById("id_espera");
        if(espera)
            espera.style.display = "none";
        if(repetido == 1)
            return;
        if(typeof messageBox == "function")
            {
            messageBox(texto);
            return;
            }
        var anterior = document.getElementById("id_aviso_permiso_web");
        if(anterior)
            anterior.parentNode.removeChild(anterior);
        var fondo = document.createElement("div");
        fondo.id = "id_aviso_permiso_web";
        fondo.style.cssText = "position: fixed; top: 0; left: 0; width: 100%; height: 100%; z-index: 2147482000; background-color: rgba(0, 0, 0, 0.45); display: flex; align-items: center; justify-content: center;";
        var caja = document.createElement("div");
        caja.style.cssText = "background-color: #ffffff; border-top: 4px solid #88010e; width: 380px; max-width: 90%; padding: 18px 22px; font-family: 'Segoe UI', Arial, Helvetica, sans-serif; font-size: 14px;";
        var parrafo = document.createElement("div");
        parrafo.style.cssText = "margin-bottom: 14px;";
        parrafo.appendChild(document.createTextNode(texto));
        var boton = document.createElement("button");
        boton.type = "button";
        boton.style.cssText = "background-color: #88010e; color: #ffffff; border: none; padding: 7px 20px; cursor: pointer; font-size: 13px;";
        boton.appendChild(document.createTextNode("ACEPTAR"));
        boton.onclick = function()
            {
            fondo.parentNode.removeChild(fondo);
            };
        caja.appendChild(parrafo);
        caja.appendChild(boton);
        fondo.appendChild(caja);
        document.body.appendChild(fondo);
        boton.focus();
        }, 0);
    }

function inicia_sesion_web()
    {
    document.addEventListener("click", marca_actividad_sesion_web, true);
    document.addEventListener("keydown", marca_actividad_sesion_web, true);
    document.addEventListener("touchstart", marca_actividad_sesion_web, true);
    document.addEventListener("input", marca_actividad_sesion_web, true);
    var enlaces = document.getElementsByTagName("a");
    var total_enlaces = enlaces.length;
    for(var i=1; i<=total_enlaces; i++)
        {
        if(enlaces[i-1].getAttribute("href") == "salir.php")
            enlaces[i-1].addEventListener("click", salir_sesion_web, false);
        }
    vigila_ajax_sesion_web();
    // Un solo aviso: el de "Sesion expirada" de js_sesion_dsft.js (lo llaman el manejador de jQuery ante un 401
    // y ajax/ajax.js) pasa a mostrar este mismo
    window.sesion_expirada_dsft = function()
        {
        muestra_aviso_sesion_web("ERROR: SESION");
        };
    // Abrir la pantalla cuenta como actividad
    senal_sesion_web(0, null);
    }

// Una sola vez por pagina aunque la barra se cargue de nuevo
if(typeof window.global_sesion_web_iniciada == "undefined")
    {
    window.global_sesion_web_iniciada = 1;
    var global_sesion_web_segundos = 120;       // espera entre renovaciones (la manda mantiene_sesion.php)
    var global_sesion_web_actividad = 1;        // 1 si hubo clic o tecla desde la renovacion anterior
    var global_sesion_web_enviando = 0;         // 1 mientras una renovacion espera respuesta (no se acumulan)
    var global_sesion_web_terminada = 0;        // 1 cuando la sesion se cerro: se muestra el aviso y no se renueva mas
    var global_sesion_web_temporizador = null;
    inicia_sesion_web();
    }
</script>
<?php
?>
