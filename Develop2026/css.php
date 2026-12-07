<?php 
/// CSS
$url = ""; 
?>
    <meta charset="utf-8">

    <link href="<?php echo $url;?>css/metro-bootstrap.css" rel="stylesheet">
    <link href="<?php echo $url;?>css/metro-bootstrap-responsive.css" rel="stylesheet">
    <link href="<?php echo $url;?>css/iconFont.css" rel="stylesheet">
    <link href="<?php echo $url;?>css/docs.css" rel="stylesheet">
    <link href="<?php echo $url;?>js/prettify/prettify.css" rel="stylesheet">
    <link rel="shortcut icon" href="favicon.ico" type="[COLOR='Red'][B]image/x-icon[/B][/COLOR]">
    <!-- Load JavaScript Libraries -->
    <script src="<?php echo $url;?>js/jquery/jquery.min.js"></script>
    <script src="<?php echo $url;?>js/jquery/jquery.widget.min.js"></script>
    <script src="<?php echo $url;?>js/jquery/jquery.mousewheel.js"></script>
    <script src="<?php echo $url;?>js/jquery/jquery.dataTables.js"></script>
    <script src="<?php echo $url;?>js/prettify/prettify.js"></script>

    <!-- Metro UI CSS JavaScript plugins -->
    <script src="<?php echo $url;?>js/load-metro.js"></script>

    <!-- Local JavaScript -->
    <script src="<?php echo $url;?>js/docs.js"></script>
    <script src="<?php echo $url;?>js/github.info.js"></script>
    
    <!-- Local JavaScript Ajax (?v=: que el navegador no use la copia vieja, sin el aviso de sesion del #065) -->
    <script language="javascript" src="<?php echo $url;?>ajax/ajax.js?v=20261205"></script>
    <!-- Aviso unico de "Sesion expirada" ante un 401 (sin jQuery UI aqui: usa su aviso propio). -->
    <script src="<?php echo $url;?>js_sesion_dsft.js?v=20261205"></script>
    
<?php
?>