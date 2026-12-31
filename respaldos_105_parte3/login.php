<?php   
// ============================================================================
// login.php - Entrada a DivaSOFT 2.0 (#076).
// Portada con el estilo de divaflor.com y tarjeta de ingreso. El formulario
// envia txtNombre y txtClave a home.php, donde valida_sesion.php comprueba la
// clave (sin cambios en esa parte).
// - login.php?login=1 : la tarjeta empieza abierta (lo usa valida_sesion.php
//   cuando alguien entra a una pagina sin sesion).
// - login.php?error=1 : la tarjeta empieza abierta con "Usuario o contrasena
//   incorrectos" (clave equivocada).
// Al abrir esta pagina se cierra cualquier sesion abierta en el navegador, asi
// nadie queda con la sesion de otra persona. (El codigo anterior lo intentaba,
// pero sin session_start() la sesion nunca se cerraba.)
// Transicion al home (#076 complemento 1): al ingresar, la tarjeta se
// desvanece y la foto queda de fondo en el home, difuminada. inicio.js guarda
// en la cookie divasoft_slide la foto con la que se ingreso; home.php la usa
// de fondo y esta pagina vuelve con esa misma foto (clave incorrecta o salir).
// ============================================================================
session_start();
if(isset($_SESSION['s_usuario']) || isset($_SESSION['s_codigo']))
    {
    session_unset();
    session_destroy();
    }

$con_error      = (isset($_GET['error']) && $_GET['error'] == '1');
$con_ingreso    = ($con_error || (isset($_GET['login']) && $_GET['login'] == '1'));
$version_inicio = "20261213b";

// Foto inicial del slider: la del ultimo ingreso (1 a 4; sin cookie, la 1).
$slide_inicio = 1;
if(isset($_COOKIE['divasoft_slide']))
    $slide_inicio = (int)$_COOKIE['divasoft_slide'];
if($slide_inicio < 1 || $slide_inicio > 4)
    $slide_inicio = 1;
?>
<!DOCTYPE html>
<html lang="es"<?php echo $con_ingreso ? '' : ' class="portada"';?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>DivaSOFT 2.0 - Ingreso</title>
<link rel="icon" href="inicio/img/favicon.png">
<link rel="preload" href="inicio/fuentes/playfair-display-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="inicio/inicio.css?v=<?php echo $version_inicio;?>">
</head>
<body>
<main class="inicio<?php echo $con_ingreso ? ' con-ingreso' : '';?>" id="id_inicio">
<?php
for($i=1; $i<=4; $i++)
    {
    $activo = ($i == $slide_inicio);
    ?>
    <div class="slide<?php echo $activo ? ' activo' : '';?>"><img src="inicio/img/home-slider-<?php echo $i;?>-2-1920.webp" srcset="inicio/img/home-slider-<?php echo $i;?>-2-960.webp 960w, inicio/img/home-slider-<?php echo $i;?>-2-1920.webp 1920w" sizes="100vw" alt=""<?php echo $activo ? ' fetchpriority="high"' : '';?>></div>
<?php
    }
?>
    <div class="velo"></div>

    <header class="cabecera">
        <img class="logo" src="inicio/img/white-logo-spanish-400.png" alt="Diva Flor" width="190" height="68">
        <a class="enlace-sitio" href="https://divaflor.com/es/">divaflor.com</a>
    </header>

    <div class="texto">
        <p class="subtitulo">Divasoft Ver. 2.0</p>
        <h1 class="titulo">Sistema informático para comercialización de flor</h1>
        <p class="lugar">Quito - Ecuador - 2026</p>
        <div><button type="button" class="boton boton-claro" id="id_boton_ingresar">Ingresar</button></div>
    </div>

    <div class="puntos" id="id_puntos"></div>
    <div class="firma">Powered by DienerSoft</div>

    <div class="panel-ingreso" id="id_panel_ingreso">
        <form class="tarjeta<?php echo $con_error ? ' con-error' : '';?>" id="id_tarjeta" name="frmLogin" action="home.php" method="post" autocomplete="on">
            <button type="button" class="cerrar" id="id_cerrar" aria-label="Cerrar">&times;</button>
            <p class="tarjeta-script">Bienvenido</p>
            <h2 class="tarjeta-titulo">Ingreso a DivaSOFT</h2>
            <p class="error" role="alert">Usuario o contraseña incorrectos</p>
            <label class="campo">
                <span class="etiqueta">Usuario</span>
                <input class="entrada" id="id_usuario" name="txtNombre" type="text" autocomplete="username" autocapitalize="off" spellcheck="false" required>
            </label>
            <label class="campo con-ojo">
                <span class="etiqueta">Contraseña</span>
                <input class="entrada" id="id_clave" name="txtClave" type="password" autocomplete="current-password" required>
                <button type="button" class="ver-clave" id="id_ver_clave" aria-label="Mostrar contraseña">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
            </label>
            <p class="aviso-mayus" id="id_aviso_mayus">Bloq Mayús está activado</p>
            <button type="submit" class="boton boton-rojo" id="id_boton_entrar">Ingresar</button>
            <p class="tarjeta-pie">© 2026 Diva Flor · DienerSoft</p>
        </form>
    </div>
</main>
<script src="inicio/inicio.js?v=<?php echo $version_inicio;?>"></script>
</body>
</html>
