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
<?php
// #111: Mapa de relaciones (consola_mapa_dsft.php). Solo se ve con el permiso
// 67 (el mismo de la hoja y del buscador de la barra). Sin ese permiso, o si
// el 67 no existe en la tabla, no sale.
if(isset($permiso[67]) && strpos((string)$permiso[67], "disabled") === false)
    {
?>
                                <li><a href="consola_mapa_dsft.php">Mapa de relaciones</a></li>
<?php
    }
?>
                            </ul>
                        </li>
                    </ul>
<?php
// #111: la caja del buscador (solo con el permiso 67). Su estilo y su codigo
// estan al final de este archivo. #112: una pildora pequena a la derecha, que
// se ensancha al escribir; el texto largo de antes queda en el title.
if(isset($permiso[67]) && strpos((string)$permiso[67], "disabled") === false)
    {
?>
                    <div id="id_buscador_barra" title="Buscar factura, guía, finca, cliente, marcación…">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-4-4"></path></svg>
                        <input type="text" id="id_texto_buscador_barra" maxlength="60" autocomplete="off" spellcheck="false" aria-label="Buscar factura, guía, finca, cliente, marcación" placeholder="BUSCAR..." />
                    </div>
<?php
    }
?>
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
<?php
// =====================================================================
// #111: BUSCADOR DE LA BARRA. Solo para quien tiene el permiso 67 (hoja
// consola_mapa_dsft.php); sin ese permiso, o si el 67 no existe en la tabla,
// no sale nada de este bloque. JavaScript simple (sin jQuery), como el de las
// sesiones web: sirve igual con css.php y con css_v4.php y no prende el
// reloj de espera. La caja va con posicion absoluta dentro de la barra: no
// mueve los menus ni el nombre del usuario, y se encoge (o se esconde) si no
// entra entre ellos. Lo usa tambien el cuadro grande de consola_mapa_dsft.php
// (crea_buscador_mapa). Busca con funciones_ajax.php?funcion=buscar_mapa_dsft.
// #112: la caja es una pildora pequena (130 x 26, gris oscuro, "BUSCAR...")
// pegada a la derecha, antes del nombre del usuario. Con el enfoque pasa a
// blanco y se ensancha hacia la izquierda (150 ms) hasta lo que necesita la
// lista (hasta 520 px, o lo que quepa sin tocar los menus); sin el enfoque y
// sin texto vuelve a ser pequena; con texto se queda ancha hasta que se borra
// o se cierra con Escape (que en la barra tambien borra lo escrito). La lista
// se alinea con su borde derecho. Cada resultado que no coincide el mismo
// trae su MOTIVO ("de STANDARD FLOWERS"), que va en gris despues de los datos.
// PARA VOLVER ATRAS (#112): restaurar este archivo desde respaldos_112.
// PARA APAGARLO RAPIDO: comentar la llamada inicia_buscador_barra(); del final.
// =====================================================================
if(isset($permiso[67]) && strpos((string)$permiso[67], "disabled") === false)
    {
?>
<style>
    nav.navigation-bar.con_buscador_dsft {position: relative;}
    #id_buscador_barra {position: absolute; top: 9px; right: 0; width: 130px; height: 26px; box-sizing: border-box; background-color: #4a4a4a; border: 1px solid #8a8a8a; border-radius: 13px; color: #c8c8c8; display: none; align-items: center; gap: 7px; padding: 0 10px; z-index: 5; cursor: text; transition: width .15s ease, background-color .15s ease, border-color .15s ease, color .15s ease;}
    #id_buscador_barra.abierta_buscador_barra {background-color: #ffffff; border-color: #ffffff; color: #555555;}
    #id_buscador_barra svg {flex: none;}
    .metro #id_buscador_barra input[type="text"].entrada_buscador_mapa, #id_buscador_barra input[type="text"].entrada_buscador_mapa {height: 20px; line-height: 20px; color: #ffffff;}
    .metro #id_buscador_barra.abierta_buscador_barra input[type="text"].entrada_buscador_mapa, #id_buscador_barra.abierta_buscador_barra input[type="text"].entrada_buscador_mapa {color: #222222;}
    #id_buscador_barra input.entrada_buscador_mapa::placeholder {color: #ffffff; font-size: 12px; letter-spacing: .04em; opacity: 1;}
    #id_buscador_barra.abierta_buscador_barra input.entrada_buscador_mapa::placeholder {color: #8a8a8a;}
    .metro input[type="text"].entrada_buscador_mapa, input[type="text"].entrada_buscador_mapa {flex: 1; min-width: 0; width: auto; height: 22px; min-height: 0; margin: 0; padding: 0; border: none; outline: none; box-shadow: none; background: transparent; color: #222222; font-size: 13px; line-height: 22px; text-transform: none; font-family: 'Segoe UI', 'Open Sans', Verdana, Arial, Helvetica, sans-serif;}
    .metro input[type="text"].entrada_buscador_mapa:focus {border: none; outline: none; box-shadow: none;}
    input.entrada_buscador_mapa::placeholder {color: #6b6b6b; font-size: 12px; opacity: 1;}
    .panel_buscador_mapa {position: absolute; z-index: 2147482000; box-sizing: border-box; background-color: #ffffff; border: 1px solid #cfcfcf; border-top: 3px solid #9a1616; border-radius: 0 0 6px 6px; box-shadow: 0 8px 24px rgba(0, 0, 0, .22); overflow-y: auto; color: #222222; font-size: 13px; line-height: 18px; text-align: left;}
    /* La fuente va en cada elemento: metro-bootstrap fija la suya en los div y los span */
    .panel_buscador_mapa div, .panel_buscador_mapa span {font-family: 'Segoe UI', 'Open Sans', Verdana, Arial, Helvetica, sans-serif; font-weight: normal;}
    .panel_buscador_mapa strong, .panel_buscador_mapa .titulo_grupo_buscador_mapa, .panel_buscador_mapa .ver_buscador_mapa, .panel_buscador_mapa .etiqueta_buscador_mapa {font-family: 'Segoe UI Semibold_', 'Open Sans Bold', 'Segoe UI', Verdana, Arial, Helvetica, sans-serif; font-weight: bold;}
    .panel_buscador_mapa .cabecera_buscador_mapa {padding: 8px 14px; font-size: 11px; color: #5f5f5f; border-bottom: 1px solid #eeeeee; display: flex; justify-content: space-between; gap: 12px;}
    .panel_buscador_mapa .cabecera_buscador_mapa strong {color: #222222;}
    .panel_buscador_mapa .titulo_grupo_buscador_mapa {padding: 8px 14px 2px; font-size: 10px; letter-spacing: .08em; color: #9a1616; border-top: 1px solid #eeeeee;}
    .panel_buscador_mapa .titulo_grupo_buscador_mapa.primero_buscador_mapa {border-top: none; padding-top: 6px;}
    .panel_buscador_mapa .titulo_grupo_buscador_mapa.color_t_buscador_mapa {color: #155a60;}
    .panel_buscador_mapa .fila_buscador_mapa {padding: 6px 14px 6px 14px; border-left: 3px solid transparent; display: flex; justify-content: space-between; align-items: center; gap: 10px; cursor: pointer;}
    .panel_buscador_mapa .fila_buscador_mapa.marcada_buscador_mapa {background-color: #fdf1f1; border-left-color: #9a1616;}
    .panel_buscador_mapa .texto_fila_buscador_mapa {min-width: 0; overflow-wrap: anywhere;}
    .panel_buscador_mapa .detalle_buscador_mapa {font-size: 11px; color: #5f5f5f;}
    .panel_buscador_mapa div.detalle_buscador_mapa {line-height: 15px;}
    .panel_buscador_mapa .motivo_buscador_mapa {font-size: 11px; color: #7d7d7d; font-style: italic;}
    .panel_buscador_mapa .ver_buscador_mapa {flex: none; font-size: 11px; color: #88010e; visibility: hidden; white-space: nowrap;}
    .panel_buscador_mapa .marcada_buscador_mapa .ver_buscador_mapa {visibility: visible;}
    .panel_buscador_mapa .etiqueta_buscador_mapa {display: inline-block; margin-left: 6px; padding: 0 6px; border-radius: 8px; background-color: #f2f2f2; border: 1px solid #cfcfcf; color: #5f5f5f; font-size: 10px; line-height: 14px; vertical-align: 1px;}
    .panel_buscador_mapa .mas_buscador_mapa {font-size: 11px; color: #88010e;}
    .panel_buscador_mapa .vacio_buscador_mapa {padding: 14px; font-size: 12px; color: #5f5f5f;}
    .panel_buscador_mapa .pie_buscador_mapa {padding: 8px 14px; font-size: 11px; color: #5f5f5f; background-color: #f7f7f7; border-top: 1px solid #eeeeee; border-radius: 0 0 6px 6px;}
</style>
<script type="text/javascript">
// Mayusculas y sin tildes.
function normaliza_buscador_mapa(texto)
    {
    return String((texto === null || texto === undefined) ? "" : texto).normalize("NFD").replace(/[\u0300-\u036f]/g, "").toUpperCase();
    }

function escapa_buscador_mapa(texto)
    {
    return String((texto === null || texto === undefined) ? "" : texto).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#39;");
    }

// El texto, escapado, con lo que coincide en negrita. La comparacion no mira
// tildes, mayusculas ni los guiones, puntos y espacios (14543434215 marca
// 145-4343 4215).
function resalta_buscador_mapa(texto, buscado)
    {
    texto = String((texto === null || texto === undefined) ? "" : texto);
    var clave = normaliza_buscador_mapa(buscado).replace(/[\-\s\.]/g, "");
    if(clave == "")
        return escapa_buscador_mapa(texto);
    var letras = "";
    var posiciones = [];
    for(var i=1; i<=texto.length; i++)
        {
        var letra = normaliza_buscador_mapa(texto.charAt(i-1));
        if(letra == "" || /[\-\s\.]/.test(letra))
            continue;
        for(var k=1; k<=letra.length; k++)
            {
            letras += letra.charAt(k-1);
            posiciones.push(i - 1);
            }
        }
    var inicio = letras.indexOf(clave);
    if(inicio < 0)
        return escapa_buscador_mapa(texto);
    var desde = posiciones[inicio];
    var hasta = posiciones[inicio + clave.length - 1] + 1;
    return escapa_buscador_mapa(texto.substring(0, desde)) + "<strong>" + escapa_buscador_mapa(texto.substring(desde, hasta)) + "</strong>" + escapa_buscador_mapa(texto.substring(hasta));
    }

function cierra_buscador_mapa(buscador)
    {
    buscador.panel.style.display = "none";
    }

function coloca_panel_buscador_mapa(buscador)
    {
    var caja = buscador.caja.getBoundingClientRect();
    var ancho_ventana = document.documentElement.clientWidth;
    var ancho = Math.min(Math.max(caja.width, 520), ancho_ventana - 16);
    // En la barra (#112) la lista se alinea con el borde derecho de la caja;
    // en el cuadro grande de la consola del mapa va centrada.
    var izquierda = (buscador.alineacion == "DERECHA") ? caja.right - ancho : caja.left + (caja.width - ancho) / 2;
    izquierda = Math.max(8, Math.min(izquierda, ancho_ventana - ancho - 8));
    buscador.panel.style.width = ancho + "px";
    buscador.panel.style.left = Math.round(izquierda + window.pageXOffset) + "px";
    buscador.panel.style.top = Math.round(caja.bottom + window.pageYOffset + 4) + "px";
    buscador.panel.style.maxHeight = Math.max(160, window.innerHeight - caja.bottom - 16) + "px";
    }

function marca_fila_buscador_mapa(buscador, indice, con_scroll)
    {
    var filas = buscador.panel.querySelectorAll(".fila_buscador_mapa");
    if(filas.length == 0)
        {
        buscador.marcada = -1;
        return;
        }
    if(indice < 0)
        indice = filas.length - 1;
    if(indice >= filas.length)
        indice = 0;
    for(var i=1; i<=filas.length; i++)
        {
        if(i - 1 == indice)
            filas[i-1].classList.add("marcada_buscador_mapa");
        else
            filas[i-1].classList.remove("marcada_buscador_mapa");
        }
    buscador.marcada = indice;
    if(con_scroll && filas[indice].scrollIntoView)
        filas[indice].scrollIntoView({block: "nearest"});
    }

function pinta_buscador_mapa(buscador, datos)
    {
    var texto = buscador.texto;
    var html = "";
    buscador.filas = [];
    if(datos.ERROR)
        html = '<div class="vacio_buscador_mapa">' + escapa_buscador_mapa(datos.ERROR) + '</div>';
    else
        {
        var cuantos = (parseInt(datos.MAS) == 1 ? "Más de " : "") + parseInt(datos.TOTAL) + (parseInt(datos.TOTAL) == 1 ? " resultado" : " resultados");
        html += '<div class="cabecera_buscador_mapa"><span>' + cuantos + ' para <strong>' + escapa_buscador_mapa(texto) + '</strong></span><span>&uarr; &darr; para moverse &middot; Enter para abrir</span></div>';
        if(buscador.tipo != "")
            {
            buscador.filas.push({ACCION: "TODOS"});
            html += '<div class="fila_buscador_mapa mas_buscador_mapa" data-indice="' + (buscador.filas.length - 1) + '"><span>&larr; Todos los tipos</span></div>';
            }
        var grupos = datos.GRUPOS || [];
        for(var g=1; g<=grupos.length; g++)
            {
            var grupo = grupos[g-1];
            html += '<div class="titulo_grupo_buscador_mapa' + (g == 1 ? " primero_buscador_mapa" : "") + (grupo.COLOR == "T" ? " color_t_buscador_mapa" : "") + '">' + escapa_buscador_mapa(grupo.TITULO) + '</div>';
            for(var f=1; f<=grupo.FILAS.length; f++)
                {
                var fila = grupo.FILAS[f-1];
                buscador.filas.push({TIPO: grupo.TIPO, CODIGO: parseInt(fila.CODIGO), LINEA: parseInt(fila.LINEA)});
                var titulo = "";
                if(fila.FIJO != "")
                    titulo += "<strong>" + escapa_buscador_mapa(fila.FIJO) + "</strong>";
                if(fila.FIJO != "" && fila.TITULO != "")
                    titulo += " &middot; ";
                titulo += resalta_buscador_mapa(fila.TITULO, texto);
                if(fila.ETIQUETA != "")
                    titulo += '<span class="etiqueta_buscador_mapa">' + escapa_buscador_mapa(fila.ETIQUETA) + '</span>';
                // #112: por que salio (cuando cuelga de una finca, una marca,
                // un cliente o un truck), en gris y despues de los datos.
                var motivo = (fila.MOTIVO !== undefined && fila.MOTIVO !== null && fila.MOTIVO != "") ? String(fila.MOTIVO) : "";
                var detalle = "";
                if(grupo.TIPO == "FACTURA")
                    {
                    if(fila.DETALLE != "" || motivo != "")
                        detalle = '<div class="detalle_buscador_mapa">' + escapa_buscador_mapa(fila.DETALLE)
                            + (motivo != "" ? '<span class="motivo_buscador_mapa">' + (fila.DETALLE != "" ? ' &middot; ' : '') + escapa_buscador_mapa(motivo) + '</span>' : '') + '</div>';
                    }
                else
                    {
                    if(fila.DETALLE != "")
                        detalle = ' <span class="detalle_buscador_mapa">&middot; ' + escapa_buscador_mapa(fila.DETALLE) + '</span>';
                    if(motivo != "")
                        detalle += ' <span class="motivo_buscador_mapa">&middot; ' + escapa_buscador_mapa(motivo) + '</span>';
                    }
                html += '<div class="fila_buscador_mapa" data-indice="' + (buscador.filas.length - 1) + '"><div class="texto_fila_buscador_mapa">' + titulo + detalle + '</div><span class="ver_buscador_mapa">Ver mapa &rarr;</span></div>';
                }
            if(buscador.tipo == "" && parseInt(grupo.TOTAL) > grupo.FILAS.length)
                {
                buscador.filas.push({ACCION: "VER", TIPO: grupo.TIPO});
                html += '<div class="fila_buscador_mapa mas_buscador_mapa" data-indice="' + (buscador.filas.length - 1) + '"><span>' + (parseInt(grupo.MAS) == 1 ? "ver los primeros " : "ver los ") + parseInt(grupo.TOTAL) + '</span></div>';
                }
            if(buscador.tipo != "" && parseInt(grupo.MAS) == 1)
                html += '<div class="vacio_buscador_mapa">Hay más: escriba algo más para acercarse.</div>';
            }
        if(grupos.length == 0)
            html += '<div class="vacio_buscador_mapa">Sin resultados para <strong>' + escapa_buscador_mapa(texto) + '</strong>.</div>';
        html += '<div class="pie_buscador_mapa">También busca por número de <strong>guía</strong>, <strong>DAE</strong>, <strong>invoice</strong>, <strong>cliente</strong> y <strong>destino</strong>.</div>';
        }
    buscador.panel.innerHTML = html;
    buscador.panel.scrollTop = 0;
    buscador.panel.style.display = "block";
    coloca_panel_buscador_mapa(buscador);
    // Marcado al entrar: el primer resultado (no "Todos los tipos").
    var primero = -1;
    for(var i=1; i<=buscador.filas.length; i++)
        {
        if(!buscador.filas[i-1].ACCION)
            {
            primero = i - 1;
            break;
            }
        }
    if(primero < 0 && buscador.filas.length > 0)
        primero = 0;
    buscador.marcada = -1;
    if(primero >= 0)
        marca_fila_buscador_mapa(buscador, primero, false);
    }

function pide_buscador_mapa(buscador)
    {
    var texto = buscador.entrada.value.replace(/\s+/g, " ").trim();
    if(texto.length < 2)
        {
        cierra_buscador_mapa(buscador);
        return;
        }
    buscador.pedido++;
    var numero = buscador.pedido;
    if(buscador.peticion)
        {
        try { buscador.peticion.abort(); } catch(error) {}
        }
    var peticion = new XMLHttpRequest();
    buscador.peticion = peticion;
    peticion.open("GET", "funciones_ajax.php?funcion=buscar_mapa_dsft&texto=" + encodeURIComponent(texto) + "&tipo=" + encodeURIComponent(buscador.tipo), true);
    peticion.timeout = 20000;
    peticion.onreadystatechange = function()
        {
        if(peticion.readyState != 4 || numero != buscador.pedido)
            return;
        buscador.peticion = null;
        // Sin sesion (401) o sin permiso (403): el aviso lo pone la barra.
        if(peticion.status == 401 || peticion.status == 403 || peticion.status == 0)
            return;
        var datos = null;
        try
            {
            datos = JSON.parse(peticion.responseText);
            }
        catch(error)
            {
            datos = {ERROR: "No se pudo buscar"};
            }
        buscador.texto = texto;
        buscador.ultimo_ms = (datos && datos.MS !== undefined) ? parseInt(datos.MS) : -1;
        pinta_buscador_mapa(buscador, datos);
        };
    peticion.send(null);
    }

// Abre el resultado: su mapa (o "ver los N" / "todos los tipos").
function abre_buscador_mapa(buscador, indice)
    {
    var fila = buscador.filas[indice];
    if(!fila)
        return;
    if(fila.ACCION == "VER" || fila.ACCION == "TODOS")
        {
        buscador.tipo = (fila.ACCION == "VER") ? fila.TIPO : "";
        pide_buscador_mapa(buscador);
        return;
        }
    var url = "consola_mapa_dsft.php?tipo=" + encodeURIComponent(fila.TIPO) + "&codigo=" + parseInt(fila.CODIGO) + (parseInt(fila.LINEA) > 0 ? "&linea=" + parseInt(fila.LINEA) : "");
    cierra_buscador_mapa(buscador);
    buscador.entrada.blur();
    // En la consola del mapa no se recarga la pagina (pushState).
    if(typeof window.ir_a_url_mapa_dsft == "function")
        window.ir_a_url_mapa_dsft(url);
    else
        window.location.href = url;
    }

function tecla_buscador_mapa(buscador, evento)
    {
    var abierto = (buscador.panel.style.display != "none");
    if(evento.key == "Escape" || evento.keyCode == 27)
        {
        cierra_buscador_mapa(buscador);
        buscador.entrada.blur();
        evento.preventDefault();
        return;
        }
    if(evento.key == "ArrowDown" || evento.keyCode == 40)
        {
        if(abierto)
            marca_fila_buscador_mapa(buscador, buscador.marcada + 1, true);
        evento.preventDefault();
        return;
        }
    if(evento.key == "ArrowUp" || evento.keyCode == 38)
        {
        if(abierto)
            marca_fila_buscador_mapa(buscador, buscador.marcada - 1, true);
        evento.preventDefault();
        return;
        }
    if(evento.key == "Enter" || evento.keyCode == 13)
        {
        evento.preventDefault();
        if(abierto && buscador.marcada >= 0)
            abre_buscador_mapa(buscador, buscador.marcada);
        }
    }

// Convierte un <input> en buscador: desde 2 letras, 250 ms entre teclas.
// caja: el elemento bajo el que se despliega la lista (la caja que lo rodea).
function crea_buscador_mapa(entrada, caja)
    {
    if(!entrada || entrada.buscador_mapa)
        return entrada ? entrada.buscador_mapa : null;
    var panel = document.createElement("div");
    panel.className = "panel_buscador_mapa";
    panel.style.display = "none";
    document.body.appendChild(panel);
    var buscador = {entrada: entrada, caja: caja || entrada, panel: panel, espera: null, pedido: 0, peticion: null, texto: "", tipo: "", filas: [], marcada: -1, ultimo_ms: -1};
    entrada.buscador_mapa = buscador;
    entrada.classList.add("entrada_buscador_mapa");
    entrada.addEventListener("input", function()
        {
        clearTimeout(buscador.espera);
        buscador.tipo = "";
        if(entrada.value.replace(/\s+/g, " ").trim().length < 2)
            {
            buscador.pedido++;
            cierra_buscador_mapa(buscador);
            return;
            }
        buscador.espera = setTimeout(function() { pide_buscador_mapa(buscador); }, 250);
        });
    entrada.addEventListener("keydown", function(evento)
        {
        tecla_buscador_mapa(buscador, evento);
        });
    entrada.addEventListener("focus", function()
        {
        buscador.caja.classList.add("activo_buscador_mapa");
        if(panel.innerHTML != "" && entrada.value.replace(/\s+/g, " ").trim() == buscador.texto && buscador.texto.length >= 2)
            {
            panel.style.display = "block";
            coloca_panel_buscador_mapa(buscador);
            }
        });
    entrada.addEventListener("blur", function()
        {
        buscador.caja.classList.remove("activo_buscador_mapa");
        });
    // El clic en la lista no le quita el foco al cuadro.
    panel.addEventListener("mousedown", function(evento)
        {
        evento.preventDefault();
        });
    panel.addEventListener("mouseover", function(evento)
        {
        var fila = evento.target.closest ? evento.target.closest(".fila_buscador_mapa") : null;
        if(fila)
            marca_fila_buscador_mapa(buscador, parseInt(fila.getAttribute("data-indice")), false);
        });
    panel.addEventListener("click", function(evento)
        {
        var fila = evento.target.closest ? evento.target.closest(".fila_buscador_mapa") : null;
        if(fila)
            abre_buscador_mapa(buscador, parseInt(fila.getAttribute("data-indice")));
        });
    // Clic fuera: cierra.
    document.addEventListener("mousedown", function(evento)
        {
        if(panel.style.display == "none")
            return;
        if(panel.contains(evento.target) || buscador.caja.contains(evento.target))
            return;
        cierra_buscador_mapa(buscador);
        });
    window.addEventListener("resize", function()
        {
        if(panel.style.display != "none")
            coloca_panel_buscador_mapa(buscador);
        });
    return buscador;
    }

// La caja de la barra va pegada a la derecha, antes del nombre del usuario
// (#112): pequena (130 px) sin el enfoque y sin texto; ancha (hasta 520 px, o
// lo que quepa hasta los menus) con el enfoque o con algo escrito. Crece hacia
// la izquierda: se fija su borde derecho y cambia el ancho. Se esconde si
// quedan menos de 150 px. Sirve tambien con la barra angosta de Metro (el
// menu plegado en un boton).
function acomoda_buscador_barra()
    {
    var caja = document.getElementById("id_buscador_barra");
    if(!caja)
        return;
    var barra = caja.closest ? caja.closest("nav") : null;
    if(!barra)
        return;
    barra.classList.add("con_buscador_dsft");
    var marco = barra.getBoundingClientRect();
    var izquierda = marco.left;
    var derecha = marco.right;
    var elementos = barra.querySelectorAll(".navigation-bar-content > .element, .navigation-bar-content > .element-divider, .navigation-bar-content > .element-menu > li, .navigation-bar-content > .pull-menu, .navigation-bar-content .place-right");
    for(var i=1; i<=elementos.length; i++)
        {
        var elemento = elementos[i-1];
        if(elemento == caja || caja.contains(elemento))
            continue;
        var lugar = elemento.getBoundingClientRect();
        if(lugar.width == 0 || lugar.height == 0 || lugar.top > marco.top + 40)
            continue;
        // En pantallas angostas Metro estira el enlace de inicio a todo el
        // ancho: lo que ocupa es su texto, no la caja entera.
        if(lugar.width > marco.width * 0.6 && document.createRange)
            {
            var rango = document.createRange();
            rango.selectNodeContents(elemento);
            var contenido = rango.getBoundingClientRect();
            if(contenido.width > 0)
                lugar = contenido;
            }
        // Lo que esta a la derecha del centro de la barra limita por la derecha.
        if(lugar.left + lugar.width / 2 > marco.left + marco.width / 2)
            derecha = Math.min(derecha, lugar.left);
        else
            izquierda = Math.max(izquierda, lugar.right);
        }
    var entrada = document.getElementById("id_texto_buscador_barra");
    var abierta = (caja.classList.contains("activo_buscador_mapa") || (entrada && entrada.value != "")) ? true : false;
    if(abierta)
        caja.classList.add("abierta_buscador_barra");
    else
        caja.classList.remove("abierta_buscador_barra");
    var espacio = derecha - izquierda - 24;
    if(espacio < 150)
        {
        caja.style.display = "none";
        return;
        }
    var ancho = Math.min(abierta ? 520 : 130, espacio);
    caja.style.width = Math.round(ancho) + "px";
    caja.style.right = Math.round(marco.right - derecha + 12) + "px";
    caja.style.display = "flex";
    if(entrada && entrada.buscador_mapa && entrada.buscador_mapa.panel.style.display != "none")
        coloca_panel_buscador_mapa(entrada.buscador_mapa);
    }

function inicia_buscador_barra()
    {
    var caja = document.getElementById("id_buscador_barra");
    var entrada = document.getElementById("id_texto_buscador_barra");
    if(!caja || !entrada || entrada.buscador_mapa)
        return;
    var buscador = crea_buscador_mapa(entrada, caja);
    buscador.alineacion = "DERECHA";
    // Escape en la barra (#112): ademas de cerrar la lista, borra lo escrito
    // para que la caja vuelva a su tamano pequeno.
    entrada.addEventListener("keydown", function(evento)
        {
        if(evento.key == "Escape" || evento.keyCode == 27)
            {
            entrada.value = "";
            buscador.pedido++;
            buscador.texto = "";
            acomoda_buscador_barra();
            }
        });
    entrada.addEventListener("input", acomoda_buscador_barra);
    caja.addEventListener("mousedown", function(evento)
        {
        if(evento.target != entrada)
            {
            evento.preventDefault();
            entrada.focus();
            }
        });
    entrada.addEventListener("focus", acomoda_buscador_barra);
    entrada.addEventListener("blur", acomoda_buscador_barra);
    window.addEventListener("resize", acomoda_buscador_barra);
    acomoda_buscador_barra();
    // Otra vez cuando terminan de cargar las letras y el menu.
    setTimeout(acomoda_buscador_barra, 300);
    setTimeout(acomoda_buscador_barra, 1500);
    }
inicia_buscador_barra();
</script>
<?php
    }
?>
