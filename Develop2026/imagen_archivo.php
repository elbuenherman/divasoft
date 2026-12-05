<?php 
// Sesion obligatoria: sin sesion responde 401 "Sesion expirada" (no redirige:
// se abre en iframes y pestanas nuevas). Ver sesion_requerida_dsft.php.
require(__DIR__."/sesion_requerida_dsft.php");
// Solo el nombre base del parametro: nunca una ruta ("../" queda afuera).
$CODIGO = basename((string)(isset($_GET["CODIGO"]) ? $_GET["CODIGO"] : ""));
$path   = __DIR__."/files/".$CODIGO;
if($CODIGO == "" || !is_file($path))
    {
    http_response_code(404);
    exit;
    }
header("Content-type: image/png");
$variable_foto = imagecreatefrompng($path);
imagepng($variable_foto);
?>