<?php
    date_default_timezone_set('America/Tegucigalpa');
	require_once ('../include/config.php');
	
    $conn = new mysqli(db_ip, db_user, db_pw, db_name);
    if (!mysqli_connect_errno()) {	  
 	   $conn->set_charset("utf8");
    } else { salida_json($stud_arr); exit; }

	//obtener codigo de vehiculo y celular de cliente  
	$currentDate = date('Y-m-d');  
	$fecha = date("Y-m-d",strtotime($currentDate."- 1 days"));  
  
	$resultsms = $conn->query("SELECT archivo
	FROM inspeccion_foto
	where date(fecha)<='2022-08-30'"); 
		if ($resultsms->num_rows > 0) {          
			while ($rowsms = $resultsms -> fetch_assoc()){                    
                $archivof=trim($rowsms["archivo"]);
				echo $archivof.'<br/>';				  	
			}
		}	
?>

