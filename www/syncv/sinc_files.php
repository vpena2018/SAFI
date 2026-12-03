<?php
date_default_timezone_set('America/Tegucigalpa');
$hoy = date('Y-m-d');

// Deshabilitar errores
error_reporting(0);
ini_set('max_execution_time', '900');

require_once('../include/config.php');

$token = getenv("API_SECRET");

?>