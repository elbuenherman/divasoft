<?php
// ============================================================================
// #110 (parte B, B4): PERMISO OBLIGATORIO PARA UNA PAGINA SUELTA.
// Lo incluyen las paginas de prueba (prueba_*.php, test.php, ver_glmocr_html.php)
// DESPUES de exigir la sesion y con la hoja en $hoja_requerida_dsft:
//     $hoja_requerida_dsft = "consola_configuracion_dsft.php";
//     require(__DIR__."/permiso_requerido_dsft.php");
// Si el usuario de la sesion no tiene el permiso de esa hoja (el de
// permiso.valor_sin_establecer_permiso, el mismo que mira verifica_permisos_url)
// responde 403 "No tiene permiso para ver esta hoja." y corta. Usa su propia
// conexion, que cierra al terminar: no depende de lo que la pagina incluya
// despues. Abierto solo (sin hoja o sin sesion) tambien responde 403.
// ============================================================================
if(php_sapi_name() != "cli")
    {
    $permiso_concedido_dsft = 0;
    $usuario_permiso_dsft   = (isset($_SESSION) && isset($_SESSION['s_codigo'])) ? (int)$_SESSION['s_codigo'] : 0;
    if(isset($hoja_requerida_dsft) && is_string($hoja_requerida_dsft) && $hoja_requerida_dsft != "" && $usuario_permiso_dsft > 0)
        {
        include("variables_globales.php");
        $link_permiso_dsft = @mysqli_connect($ip_bd, $usuario_bd, $password_bd, $instancia_bd);
        if($link_permiso_dsft)
            {
            $sql_permiso_dsft = "SELECT
                COUNT(*) AS TOTAL
                FROM usuario_permiso up
                INNER JOIN permiso p ON p.codigo_permiso = up.codigo_permiso
                WHERE up.codigo_usuario = ".$usuario_permiso_dsft."
                  AND p.valor_sin_establecer_permiso = '".mysqli_real_escape_string($link_permiso_dsft, $hoja_requerida_dsft)."'";
            $resultado_permiso_dsft = @mysqli_query($link_permiso_dsft, $sql_permiso_dsft);
            if($resultado_permiso_dsft && mysqli_num_rows($resultado_permiso_dsft) == 1)
                {
                $fila_permiso_dsft = mysqli_fetch_assoc($resultado_permiso_dsft);
                if((int)$fila_permiso_dsft["TOTAL"] > 0)
                    $permiso_concedido_dsft = 1;
                }
            mysqli_close($link_permiso_dsft);
            }
        }
    if($permiso_concedido_dsft != 1)
        {
        if(!headers_sent())
            {
            http_response_code(403);
            header("Content-Type: text/plain; charset=UTF-8");
            }
        echo "No tiene permiso para ver esta hoja.";
        exit;
        }
    }
