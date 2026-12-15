<?php   
include("variables_globales.php");
include("funciones.php");
include("valida_sesion.php");
// Fondo del home (#076 complemento 1): la misma foto con la que se ingreso
// (cookie divasoft_slide, la deja inicio/inicio.js al enviar la clave), muy
// difuminada. Al ingresar, la tarjeta se desvanece y la foto queda de fondo
// (animacion en inicio/home.css). Sin cookie o con un valor raro, la foto 1.
$fondo_home = 1;
if(isset($_COOKIE['divasoft_slide']))
    $fondo_home = (int)$_COOKIE['divasoft_slide'];
if($fondo_home < 1 || $fondo_home > 4)
    $fondo_home = 1;
$version_inicio = "20261213b";
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<?php
include("css.php");
?>
<link rel="stylesheet" href="inicio/home.css?v=<?php echo $version_inicio;?>" />
<title>Divasoft - HOME</title>
</head>
<body class="metro">
    <div class="fondo-home" aria-hidden="true"><img src="inicio/img/home-slider-<?php echo $fondo_home;?>-2-1920.webp" srcset="inicio/img/home-slider-<?php echo $fondo_home;?>-2-960.webp 960w, inicio/img/home-slider-<?php echo $fondo_home;?>-2-1920.webp 1920w" sizes="100vw" alt="" fetchpriority="high" /></div>
    <header class="bg-dark barra-home" data-load="barra_navegacion.php"></header>
</body>
</html>
