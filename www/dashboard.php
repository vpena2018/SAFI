<?php
require_once('include/framework.php');
require_once('include/dashboards/main_dashboard.php');

if (!tiene_permiso(1)) {
  echo getHtmlMessageRestriction();
}

if (tiene_permiso(1)) {
  //vehículos en mantenimiento
  //asignación de trabajo y actividades de mecánicos y lavadores
  //Orden servicio
  $result_servicio = getResumenServicios();

  if ($result_servicio != false) {
    if ($result_servicio->num_rows > 0) {
      $row_servicio = $result_servicio->fetch_assoc();
    }
  }

  // actividades repuestos
  $result_repuestos = getResumenRepuestos();
  if ($result_repuestos != false) {
    if ($result_repuestos->num_rows > 0) {
      $row_repuestos = $result_repuestos->fetch_assoc();
    }
  }

  // actividades repuestos averia
  $result_repuestos_averia = getResumenAverias();

  if ($result_repuestos_averia != false) {
    if ($result_repuestos_averia->num_rows > 0) {
      $row_repuestos_averia = $result_repuestos_averia->fetch_assoc();
    }
  }

  //$ordenes_servicio=get_dato_sql('servicio','count(*)',' where );
  ?>

  <style>
    .dashboard-panel {
      padding: 1.25rem;
      background: #f4f6f9;
    }

    .dashboard-heading {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 1.25rem;
      padding: .25rem .25rem .85rem;
      border-bottom: 1px solid #e3e8ef;
    }

    .dashboard-heading h4 {
      margin: 0;
      color: #263449;
      font-weight: 600;
    }

    .dashboard-heading p {
      margin: .25rem 0 0;
      color: #718096;
      font-size: .9rem;
    }

    .dashboard-section-title {
      margin: .5rem 0 .85rem;
      color: #66758a;
      font-size: .78rem;
      font-weight: 700;
      letter-spacing: .06em;
      text-transform: uppercase;
    }

    .dashboard-panel .info-box {
      min-height: 88px;
      margin-bottom: 1rem;
      border: 1px solid #e8edf3;
      border-radius: .45rem;
      background: #fff;
      box-shadow: 0 2px 8px rgba(35, 55, 80, .06);
      transition: transform .15s ease, box-shadow .15s ease;
    }

    .dashboard-panel .info-box:hover {
      transform: translateY(-2px);
      box-shadow: 0 5px 14px rgba(35, 55, 80, .1);
    }

    .dashboard-panel .info-box-icon {
      width: 66px;
      border-radius: .4rem 0 0 .4rem;
      font-size: 1.35rem;
    }

    .dashboard-panel .info-box-text {
      color: #69788d;
      font-size: .78rem;
      font-weight: 600;
      line-height: 1.35;
      white-space: normal;
    }

    .dashboard-panel .info-box-number {
      margin-top: .2rem;
      color: #263449;
      font-size: 1.35rem;
      font-weight: 700;
      line-height: 1.3;
    }

    .dashboard-panel .summary-box .info-box-number {
      font-size: 1rem;
    }

    .dashboard-chart-card {
      overflow: hidden;
      border: 1px solid #e6ebf1;
      border-radius: .5rem;
      box-shadow: 0 3px 12px rgba(35, 55, 80, .07);
    }

    .dashboard-chart-card .card-header {
      padding: 1rem 1.25rem;
      border-bottom: 1px solid #edf0f4;
      background: #fff;
    }

    .dashboard-chart-card .card-title {
      margin: 0;
      color: #263449;
      font-size: 1.05rem;
      font-weight: 600;
    }

    .dashboard-chart-card .chart-subtitle {
      margin: .25rem 0 0;
      color: #8290a3;
      font-size: .85rem;
    }

    .dashboard-chart-wrap {
      position: relative;
      height: 370px;
    }

    @media (max-width: 575.98px) {
      .dashboard-panel {
        padding: .85rem;
      }

      .dashboard-heading {
        align-items: flex-start;
      }

      .dashboard-heading h4 {
        font-size: 1.15rem;
      }

      .dashboard-chart-wrap {
        height: 330px;
      }
    }
  </style>

  <div class="card-body dashboard-panel">
    <div class="dashboard-heading">
      <div>
        <h4><i class="fas fa-tachometer-alt text-info mr-2" aria-hidden="true"></i>Resumen del taller</h4>
        <p>Estado actual de los vehículos y actividades de mantenimiento</p>
      </div>
      <span class="badge badge-light border text-muted px-3 py-2"><i class="fas fa-chart-bar mr-1"></i> Operaciones</span>
    </div>
    <div class="dashboard-section-title">Resumen general</div>
    <!-- <h5 class="text-secondary">Vehiculos en Taller</h5> -->

    <div class="row">
      <div class="col-12 col-sm-4 col-lg">
        <div class="info-box">
          <span class="info-box-icon bg-info elevation-1"><i class="fas fa-calculator" style="color:white"></i></span>

          <div class="info-box-content">
            <span class="info-box-text"><a href="#" onclick="abrir_resumen('Total de Vehiculos en Taller','r1')">Total de
                Vehiculos en Taller</a></span>
            <span class="info-box-number">
              <?php echo formato_numero($row_servicio['total']); ?>

            </span>
          </div>
          <!-- /.info-box-content -->
        </div>
        <!-- /.info-box -->
      </div>
      <!-- /.col -->

      <div class="col-12 col-sm-4 col-lg">
        <div class="info-box">
          <span class="info-box-icon bg-secondary elevation-1"><i class="fas fa-check-double"
              style="color:white"></i></span>

          <div class="info-box-content">
            <span class="info-box-text"><a href="#" onclick="abrir_resumen('Pendientes de Autorizar','r2')">Pendientes de
                Autorizar</a></span>
            <span class="info-box-number">
              <?php echo formato_numero($row_servicio['pendiente']); ?>

            </span>
          </div>
          <!-- /.info-box-content -->
        </div>
        <!-- /.info-box -->
      </div>
      <!-- /.col -->


      <div class="col-12 col-sm-4 col-lg">
        <div class="info-box summary-box">
          <span class="info-box-icon bg-warning elevation-1"><i class="fas fa-check-double"
              style="color:white"></i></span>

          <div class="info-box-content">
            <span class="info-box-text">Actividades y Repuestos Pendientes de Autorizar</span>
            <span class="info-box-number">
              Servicio: <?php echo formato_numero($row_repuestos['total']); ?> Avería:
              <?php echo formato_numero($row_repuestos_averia['total']); ?>

            </span>
          </div>
          <!-- /.info-box-content -->
        </div>
        <!-- /.info-box -->
      </div>
      <!-- /.col -->
    </div>


    <div class="dashboard-section-title">Estado de los vehículos</div>
    <div class="row">
      <!-- /.row -->

      <div class="col-12 col-sm-6 col-lg">
        <div class="info-box mb-3">
          <span class="info-box-icon bg-danger elevation-1"><i class="fas fa-car" style="color:white"></i></span>

          <div class="info-box-content">
            <span class="info-box-text"><a href="#" onclick="abrir_resumen('Aprobado','r3')">Aprobado</a></span>
            <span class="info-box-number"><?php echo formato_numero($row_servicio['aprobada']); ?>

            </span>
          </div>
          <!-- /.info-box-content -->
        </div>
        <!-- /.info-box -->
      </div>
      <!-- /.col -->

      <!-- fix for small devices only -->
      <div class="clearfix hidden-md-up"></div>

      <div class="col-12 col-sm-6 col-lg">
        <div class="info-box mb-3">
          <span class="info-box-icon bg-success elevation-1"><i class="fas fa-car-alt" style="color:white"></i></span>

          <div class="info-box-content">
            <span class="info-box-text"><a href="#" onclick="abrir_resumen('En Proceso','r4')">En Proceso</a></span>
            <span class="info-box-number"><?php echo formato_numero($row_servicio['enproceso']); ?>

            </span>
          </div>
          <!-- /.info-box-content -->
        </div>
        <!-- /.info-box -->
      </div>
      <!-- /.col -->
      <div class="col-12 col-sm-6 col-lg">
        <div class="info-box mb-3">
          <span class="info-box-icon bg-warning elevation-1"><i class="fas fa-car-crash" style="color:white"></i></span>

          <div class="info-box-content">
            <span class="info-box-text"><a href="#" onclick="abrir_resumen('En Paro','r5')">En Paro</a></span>
            <span class="info-box-number"><?php echo formato_numero($row_servicio['paro']); ?> </span>
          </div>
          <!-- /.info-box-content -->
        </div>
        <!-- /.info-box -->
      </div>
      <!-- /.col -->

      <!-- /.col -->
      <div class="col-12 col-sm-6 col-lg">
        <div class="info-box mb-3">
          <span class="info-box-icon bg-primary elevation-1"><i class="fas fa-car-side" style="color:white"></i></span>

          <div class="info-box-content">
            <span class="info-box-text"><a href="#" onclick="abrir_resumen('Externo','r6')">Externo</a></span>
            <span class="info-box-number"><?php echo formato_numero($row_servicio['externo']); ?> </span>
          </div>
          <!-- /.info-box-content -->
        </div>
        <!-- /.info-box -->
      </div>
      <!-- /.col -->
    </div>
    <!-- /.row -->

    <!--Grid otros estados 
    <div class="row" style=<?php echo '"' . ocultarRowDiv(1) . '"'; ?>>
      <div class="col-sm-6">
        <table class="table table-bordered table-striped table-hover table-sm">
          <thead class="table-dark">
            <tr>
              <th>Vendedor</th>
              <th>Estado</th>
              <th class="text-end">Cantidad</th>
            </tr>
          </thead>
          <tbody>
            
          </tbody>
        </table>
      </div>
    </div>
     
-->


    <div class="row mt-4">
      <div class="col-12">

        <div class="card dashboard-chart-card">
          <div class="card-header">
            <h5 class="card-title"><i class="fas fa-chart-line text-info mr-2"></i>Estadísticas mensuales</h5>
            <p class="chart-subtitle">Órdenes de servicio por tipo de mantenimiento</p>


          </div><!-- /.card-header -->
          <div class="card-body p-3 p-md-4">
            <div class="tab-content p-0 dashboard-chart-wrap">
              <!-- Morris chart - Sales -->
              <div class="chart tab-pane active h-100" id="revenue-chart">
                <canvas id="revenue-chart-canvas" aria-label="Órdenes por tipo de mantenimiento y mes"
                  role="img"></canvas>
              </div>
              <div class="chart tab-pane" id="sales-chart" style="position: relative; height: 300px;">
                <canvas id="sales-chart-canvas" height="300" style="height: 300px;"></canvas>
              </div>
            </div>
          </div><!-- /.card-body -->
        </div>
        <!-- /.card -->
      </div>
    </div>

  </div>

  <script type="text/javascript">

    var salesChartCanvas = document.getElementById('revenue-chart-canvas').getContext('2d');

    var salesChartData = {
      labels: [
        <?php

        //GRAFICO
        $meses = 5; // maximo  meses
      
        $ds1 = "";
        $ds2 = "";
        $ds3 = "";
        $ds4 = "";
        $ds5 = "";
        $ds6 = "";
        $ds7 = "";
        $ds8 = "";
        $ds9 = "";

        $sqladd = "";
        $sqlcampos = "";

        for ($i = $meses; $i >= 1; $i--) {
          echo "'" . date("F", strtotime(date('Y-m-01') . " -$i months")) . "'"; //Y-m%
          $mesactual = date("m", strtotime(date('Y-m-01') . " -$i months"));
          $sqlcampos .= " ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=1 ,1,0)) AS ds1" . ($i + 1) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=2 ,1,0)) AS ds2" . ($i + 1) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=3 ,1,0)) AS ds3" . ($i + 1) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=4 ,1,0)) AS ds4" . ($i + 1) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=5 ,1,0)) AS ds5" . ($i + 1) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=6 ,1,0)) AS ds6" . ($i + 1) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=7 ,1,0)) AS ds7" . ($i + 1) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=8 ,1,0)) AS ds8" . ($i + 1) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=9 ,1,0)) AS ds9" . ($i + 1);
          if ($i >= 1) {
            echo ",";
          }
        }
        $i = 1;
        echo "'" . date("F", strtotime(date('Y-m-01') . " ")) . "'"; //Y-m%
        $mesactual = date("m", strtotime(date('Y-m-01') . ""));
        $sqlcampos .= " ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=1 ,1,0)) AS ds1" . ($i) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=2 ,1,0)) AS ds2" . ($i) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=3 ,1,0)) AS ds3" . ($i) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=4 ,1,0)) AS ds4" . ($i) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=5 ,1,0)) AS ds5" . ($i) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=6 ,1,0)) AS ds6" . ($i) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=7 ,1,0)) AS ds7" . ($i) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=8 ,1,0)) AS ds8" . ($i) . "
                            ,SUM(if( MONTH(fecha)=" . $mesactual . " and id_tipo_mant=9 ,1,0)) AS ds9" . ($i);



        $sqladd = " and fecha>='" . date("Y-m-d", strtotime(date('Y-m-01') . " -$meses months")) . "'";

        $result_grafico = sql_select(
          "SELECT 1 as campo
           
               $sqlcampos
              
              FROM servicio 
              WHERE  id_tienda=" . $_SESSION['tienda_id'] . "   $sqladd
              AND id_estado=22
             "
        );

        $coma = "";
        if ($result_grafico != false) {
          if ($result_grafico->num_rows > 0) {

            $row_grafico = $result_grafico->fetch_assoc();

            for ($i = ($meses + 1); $i >= 1; $i--) {
              $ds1 .= $coma . $row_grafico['ds1' . $i];
              $ds2 .= $coma . $row_grafico['ds2' . $i];
              $ds3 .= $coma . $row_grafico['ds3' . $i];
              $ds4 .= $coma . $row_grafico['ds4' . $i];
              $ds5 .= $coma . $row_grafico['ds5' . $i];
              $ds6 .= $coma . $row_grafico['ds6' . $i];
              $ds7 .= $coma . $row_grafico['ds7' . $i];
              $ds8 .= $coma . $row_grafico['ds8' . $i];
              $ds9 .= $coma . $row_grafico['ds9' . $i];
              $coma = ", ";
            }

          }

        }

        ?>
      ],
      datasets: [
        {
          label: 'Mant. Propio',
          backgroundColor: 'rgba(255, 99, 132,0.8)',
          borderColor: 'rgb(255, 99, 132)',
          data: [<?php echo $ds1; ?>]
        },
        {
          label: 'Mant. Propio En Talleres Externos',
          backgroundColor: 'rgba(255, 159, 64,0.7)',
          borderColor: 'rgb(255, 159, 64)',
          data: [<?php echo $ds2; ?>]
        },
        {
          label: 'Mant. Por Averías Cobrable',
          backgroundColor: 'rgba(75, 210, 192,0.7)',
          borderColor: 'rgb(75, 210, 192)',
          data: [<?php echo $ds3; ?>]
        },
        {
          label: 'Mant. Por Averías Para Aseguradoras',
          backgroundColor: 'rgba(255, 205, 86,0.7)',
          borderColor: 'rgb(255, 205, 86)',
          data: [<?php echo $ds4; ?>]
        },
        {
          label: 'Mant. A Terceros',
          backgroundColor: 'rgba(54, 162, 250,0.7)',
          borderColor: 'rgb(54, 162, 250)',
          data: [<?php echo $ds5; ?>]
        },
        {
          label: 'Lavado De Vehículos',
          backgroundColor: 'rgba(45, 45, 45,0.7)',
          borderColor: 'rgb(45, 45, 45)',
          data: [<?php echo $ds6; ?>]
        },
        {
          label: 'Mant. en taller agencia',
          backgroundColor: 'rgba(201, 203, 207,0.7)',
          borderColor: 'rgb(201, 203, 207)',
          data: [<?php echo $ds7; ?>]
        },
        {
          label: 'Reparacion en taller de pintura',
          backgroundColor: 'rgba(255, 159, 150,0.7)',
          borderColor: 'rgb(255, 159, 150)',
          data: [<?php echo $ds8; ?>]
        },
        {
          label: 'Taller de AC',
          backgroundColor: 'rgba(75, 210, 192,0.7)',
          borderColor: 'rgb(75, 210, 192,)',
          data: [<?php echo $ds9; ?>]
        }
      ]
    }

    var salesChartOptions = {
      maintainAspectRatio: false,
      responsive: true,
      layout: {
        padding: { top: 8, right: 8, bottom: 0, left: 4 }
      },
      legend: {
        display: true,
        position: 'bottom',
        labels: {
          boxWidth: 12,
          padding: 16,
          fontColor: '#59677a',
          fontSize: 11,
          usePointStyle: true
        }
      },
      tooltips: {
        mode: 'index',
        intersect: false,
        backgroundColor: 'rgba(35, 48, 66, .94)',
        titleFontSize: 12,
        bodyFontSize: 12,
        xPadding: 10,
        yPadding: 8
      },
      hover: {
        mode: 'index',
        intersect: false
      },
      scales: {
        xAxes: [{
          gridLines: { display: false, drawBorder: false },
          ticks: { fontColor: '#718096', maxRotation: 0, autoSkip: false }
        }],
        yAxes: [{
          gridLines: { color: 'rgba(115, 132, 153, .12)', drawBorder: false },
          ticks: {
            beginAtZero: true,
            precision: 0,
            fontColor: '#718096',
            padding: 10
          }
        }]
      }
    }

    // This will get the first returned node in the jQuery collection.
    var salesChart = new Chart(salesChartCanvas, {
      type: 'bar',
      data: salesChartData,
      options: salesChartOptions
    }
    )

    function abrir_resumen(titulo, resumen, marca) {
      console.log(resumen);
      // Aquí puedes agregar la lógica para abrir el resumen correspondiente
      modalwindow2(
        titulo,
        'dashboard_extdata.php?cmd=' + resumen + '&marca=' + marca
      );
    }

  </script>
  <?php
}
?>