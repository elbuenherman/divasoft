<?php  
include ("valida_sesion.php");
session_unset();
session_destroy();
// Vuelve a la entrada (#076).
header("Location: login.php");
exit;
?>