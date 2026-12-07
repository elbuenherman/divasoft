<?php 
// ============================================================================
//  upload.php
//  Sube una imagen a files/ desde las consolas de productos, de categorias de
//  productos y la utilidad de imagenes (AJAX con FormData, campo "imagen").
//  Responde el nombre con que quedo guardada; la consola la muestra como
//  'files/'+nombre.
//  Seguridad (revision del 5 dic): sesion obligatoria; solo jpg, jpeg o png,
//  con contenido de imagen real (getimagesize); se guarda con un nombre
//  generado, nunca el original; files/ no ejecuta PHP (files/.htaccess).
// ============================================================================
require(__DIR__."/sesion_requerida_dsft.php");

// Solo por AJAX, como antes (las consolas mandan X-Requested-With).
if(empty($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest')
    {
    http_response_code(400);
    echo "Error: pedido no valido";
    exit;
    }
if(!isset($_FILES['imagen']) || $_FILES['imagen']['error'] != UPLOAD_ERR_OK || !is_uploaded_file($_FILES['imagen']['tmp_name']))
    {
    http_response_code(400);
    echo "Error: no llego la imagen";
    exit;
    }

// Extension permitida y contenido de imagen real: el nombre y el tipo que
// manda el navegador se pueden falsificar; getimagesize lee el archivo.
$extension    = strtolower(pathinfo((string)$_FILES['imagen']['name'], PATHINFO_EXTENSION));
$datos_imagen = @getimagesize($_FILES['imagen']['tmp_name']);
if(!in_array($extension, array("jpg", "jpeg", "png"), true) || $datos_imagen === false
   || ($datos_imagen[2] != IMAGETYPE_JPEG && $datos_imagen[2] != IMAGETYPE_PNG))
    {
    http_response_code(400);
    echo "Error: solo se aceptan imagenes jpg, jpeg o png";
    exit;
    }

// Nombre generado (nunca el original), con la extension del contenido real.
$extension_real = ($datos_imagen[2] == IMAGETYPE_PNG) ? "png" : "jpg";
$aleatorio      = function_exists("random_bytes") ? bin2hex(random_bytes(8)) : md5(uniqid(mt_rand(), true));
$nombre         = date("Ymd_His")."_".substr($aleatorio, 0, 16).".".$extension_real;

$carpeta = __DIR__."/files/";
if(!is_dir($carpeta))
    mkdir($carpeta, 0755);
if(!move_uploaded_file($_FILES['imagen']['tmp_name'], $carpeta.$nombre))
    {
    http_response_code(500);
    echo "Error: no se pudo guardar la imagen";
    exit;
    }
echo $nombre;
