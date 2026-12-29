<?php
// ../01-views/modals/modal_dashboard_seguimiento.php
// v2.1: la informacion monetaria (tarjeta de monto, columnas e indicadores de importes y nota de valorizacion) solo se
// renderiza para Super Administrador y Administrador. Los demas perfiles reciben un marcado sin elementos monetarios; el
// JavaScript se adapta ademas a la autorizacion que comunica el servidor en cada respuesta (visibilidad_monetaria).
$panelConImportes = function_exists('perfilPuedeVerImportesPanelAnaliticaSeguimiento')
    && perfilPuedeVerImportesPanelAnaliticaSeguimiento($_SESSION['usuario']['perfil'] ?? null);
$panelColumnaSuperior = $panelConImportes ? 'col-lg-3' : 'col-lg-4';
$panelColumnasMateriales = $panelConImportes ? 10 : 7;
$panelColumnasJornales = $panelConImportes ? 5 : 4;
$panelTarjetaEstadoJornales = <<<'HTML'
                  <div class="dashboard-jornal-kpi" data-jornal-kpi="estado" data-tono="gris">
                    <dt><i class="fas fa-info-circle" aria-hidden="true"></i> Estado</dt>
                    <dd></dd>
                  </div>
HTML;
?>
<style>
  /* Ancho local del Panel de analitica (no altera .modal-xl global ni otros modales). */
  @media (min-width: 992px) {
    #modalDashboardSeguimiento .modal-dialog {
      max-width: 95vw;
      max-width: min(95vw, 1560px);
    }
  }

  #dashboardSeguimientoJornalesResumen .dashboard-jornales-kpis {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .5rem;
    margin: 0;
  }

  #dashboardSeguimientoJornalesResumen .dashboard-jornales-kpis + .dashboard-jornales-kpis {
    margin-top: .5rem;
  }

  #dashboardSeguimientoJornalesResumen .dashboard-jornal-kpi {
    --fondo-kpi: #6c757d;
    min-width: 0;
    border-radius: .5rem;
    overflow: hidden;
    color: #fff;
    background: var(--fondo-kpi);
    text-align: center;
  }

  #dashboardSeguimientoJornalesResumen [data-tono="gris-azulado"] { --fondo-kpi: #405f73; }
  #dashboardSeguimientoJornalesResumen [data-tono="azul"] { --fondo-kpi: #0075cd; }
  #dashboardSeguimientoJornalesResumen [data-tono="petroleo"] { --fondo-kpi: #193b59; }
  #dashboardSeguimientoJornalesResumen [data-tono="verde"] { --fondo-kpi: #288329; }
  #dashboardSeguimientoJornalesResumen [data-tono="rojo"] { --fondo-kpi: #c82333; }
  #dashboardSeguimientoJornalesResumen [data-tono="rojo-intenso"] { --fondo-kpi: #b51b25; }

  #dashboardSeguimientoJornalesResumen dt {
    padding: .1875rem .625rem;
    background: rgba(0, 0, 0, .14);
    font-size: .6875rem;
    line-height: 1.125;
    text-transform: uppercase;
  }

  #dashboardSeguimientoJornalesResumen dt i {
    margin-right: .3rem;
  }

  #dashboardSeguimientoJornalesResumen dd {
    display: grid;
    align-content: center;
    min-height: 2.3125rem;
    padding: .25rem .625rem;
    margin: 0;
    font-family: "Arial Black", "Arial", sans-serif;
    font-weight: 900;
    font-variant-numeric: tabular-nums;
    font-size: clamp(1.25rem, 2vw, 1.625rem);
    line-height: 1.1;
    overflow-wrap: anywhere;
  }

<?php if ($panelConImportes) { ?>
  #dashboardSeguimientoJornalesResumen .dashboard-jornales-kpis--importes dd {
    font-size: clamp(1.125rem, 1.6vw, 1.375rem);
  }
<?php } ?>

  #dashboardSeguimientoJornalesResumen [data-jornal-kpi="estado"] dd {
    font-size: clamp(1rem, 1.25vw, 1.125rem);
    text-transform: uppercase;
  }

<?php if ($panelConImportes) { ?>
  @media (max-width: 575.98px) {
    #dashboardSeguimientoJornalesResumen .dashboard-jornales-kpis--importes {
      grid-template-columns: minmax(0, 1fr);
    }
  }
<?php } ?>

  @media (min-width: 768px) {
    #dashboardSeguimientoJornalesResumen .dashboard-jornales-kpis--cantidades {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }
  }

  @media (min-width: 1200px) {
    #dashboardSeguimientoJornalesResumen .dashboard-jornales-kpis--cantidades {
      grid-template-columns: repeat(5, minmax(0, 1fr));
    }

<?php if ($panelConImportes) { ?>

    #dashboardSeguimientoJornalesResumen .dashboard-jornales-kpis--importes {
      grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr) minmax(0, 1.2fr) minmax(0, .85fr);
    }
<?php } ?>
  }

  /* v2.1 (version operativa): un unico grupo de seis indicadores. 1.200 px o mas: seis en una fila; 768 a 1.199 px:
     tres y tres (regla existente); menos de 768 px: dos, dos y dos (regla base). */
  @media (min-width: 1200px) {
    #dashboardSeguimientoJornalesResumen .dashboard-jornales-kpis--cantidades.dashboard-jornales-kpis--seis {
      grid-template-columns: repeat(6, minmax(0, 1fr));
    }
  }
</style>
<!-- Modal: Panel de analitica -->
<div class="modal fade" id="modalDashboardSeguimiento" tabindex="-1" role="dialog" aria-labelledby="modalDashboardSeguimientoLabel" aria-hidden="true" data-backdrop="static" data-keyboard="false">

  <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
    <div class="modal-content">

      <div class="modal-header py-3">

          <div>
              <h3 class="modal-title font-weight-bold mb-1" id="modalDashboardSeguimientoLabel">
                  <i class="fas fa-chart-line mr-2"></i>Panel de anal&iacute;tica
              </h3>

              <div id="modalDashboardSeguimientoContexto" class="text-dark font-weight-bold">
                  ID: <span data-dashboard-field="id_previsita">-</span>
              </div>
          </div>

          <button type="button" class="close ml-auto" data-dismiss="modal" aria-label="Cerrar">
              <span aria-hidden="true">&times;</span>
          </button>

      </div>

      <div class="modal-body" id="modalDashboardSeguimientoBody">
        <!-- El Panel se completa por AJAX (obtenerDashboardSeguimiento). -->
        <div id="dashboardSeguimientoEstadoCarga" class="text-muted small mb-2 d-none"></div>
        <div class="card card-outline card-secondary mb-3">
          <div class="card-body py-2">
            <div class="row">
              <div class="col-12 col-md-3 mb-2 mb-md-0">
                <span class="text-muted d-block small text-uppercase">Cliente</span>
                <span class="font-weight-bold" data-dashboard-field="cliente">-</span>
              </div>
              <div class="col-12 col-md-3 mb-2 mb-md-0">
                <span class="text-muted d-block small text-uppercase">CUIT</span>
                <span class="font-weight-bold" data-dashboard-field="cuit">-</span>
              </div>
              <div class="col-12 col-md-3 mb-2 mb-md-0">
                <span class="text-muted d-block small text-uppercase">Presupuesto</span>
                <span class="font-weight-bold" data-dashboard-field="presupuesto">-</span>
              </div>
              <div class="col-12 col-md-3">
                <span class="text-muted d-block small text-uppercase">Estado actual</span>
                <span class="badge badge-info" data-dashboard-field="estado_actual" tabindex="0">-</span>
              </div>
            </div>
          </div>
        </div>

        <div class="row">
          <div class="col-12 col-sm-6 <?php echo $panelColumnaSuperior; ?>">
            <div class="info-box">
              <span class="info-box-icon bg-info elevation-1"><i class="fas fa-calendar-alt"></i></span>
              <div class="info-box-content">
                <span class="info-box-text">Inicio del circuito</span>
                <span class="info-box-number" data-dashboard-kpi="inicio">-</span>
              </div>
            </div>
          </div>

          <div class="col-12 col-sm-6 <?php echo $panelColumnaSuperior; ?>">
            <div class="info-box">
              <span class="info-box-icon bg-success elevation-1"><i class="fas fa-clock"></i></span>
              <div class="info-box-content">
                <span class="info-box-text">D&iacute;as transcurridos</span>
                <span class="info-box-number" data-dashboard-kpi="dias_transcurridos">-</span>
              </div>
            </div>
          </div>

          <?php if ($panelConImportes) { ?>
          <div class="col-12 col-sm-6 col-lg-3" data-panel-monetario>
            <div class="info-box">
              <span class="info-box-icon bg-warning elevation-1"><i class="fas fa-dollar-sign"></i></span>
              <div class="info-box-content">
                <span class="info-box-text">Monto presupuestado</span>
                <span class="info-box-number" data-dashboard-kpi="monto_presupuestado">-</span>
              </div>
            </div>
          </div>
          <?php } ?>

          <div class="col-12 col-sm-6 <?php echo $panelColumnaSuperior; ?>">
            <div class="info-box">
              <span class="info-box-icon bg-secondary elevation-1"><i class="fas fa-dolly-flatbed"></i></span>
              <div class="info-box-content">
                <span class="info-box-text" tabindex="0" title="Avance promedio de la solicitud confirmada de materiales presupuestados. No mide entrega ni consumo.">Materiales solicitados</span>
                <span class="info-box-number" data-dashboard-kpi="materiales_solicitados">-</span>
              </div>
            </div>
          </div>
        </div>

        <div class="card card-outline card-primary mb-3 collapsed-card dashboard-seguimiento-card">
          <div class="card-header py-2">
            <h5 class="card-title mb-0">
              <i class="fas fa-tasks mr-2"></i>Duraci&oacute;n del circuito
            </h5>
            <div class="card-tools">
              <button type="button" class="btn btn-tool" data-card-widget="collapse" aria-label="Expandir o contraer">
                <i class="fas fa-plus"></i>
              </button>
            </div>
          </div>
          <div class="card-body p-2">
            <div class="table-responsive">
              <table class="table table-bordered table-sm table-hover mb-0">
                <thead class="thead-light">
                  <tr>
                    <th>Etapa</th>
                    <th class="text-center">Inicio</th>
                    <th class="text-center">Fin</th>
                    <th class="text-center">D&iacute;as</th>
                    <th class="text-center">Estado</th>
                  </tr>
                </thead>
                <tbody id="dashboardSeguimientoEtapasBody">
                  <tr data-etapa="previsita">
                    <td>Previsita / solicitud</td>
                    <td class="text-center" data-etapa-field="inicio">-</td>
                    <td class="text-center" data-etapa-field="fin">-</td>
                    <td class="text-center" data-etapa-field="dias">-</td>
                    <td class="text-center"><span class="badge badge-secondary" data-etapa-field="estado">-</span></td>
                  </tr>
                  <tr data-etapa="visita">
                    <td>Visita</td>
                    <td class="text-center" data-etapa-field="inicio">-</td>
                    <td class="text-center" data-etapa-field="fin">-</td>
                    <td class="text-center" data-etapa-field="dias">-</td>
                    <td class="text-center"><span class="badge badge-secondary" data-etapa-field="estado">-</span></td>
                  </tr>
                  <tr data-etapa="presupuesto">
                    <td>Presupuesto</td>
                    <td class="text-center" data-etapa-field="inicio">-</td>
                    <td class="text-center" data-etapa-field="fin">-</td>
                    <td class="text-center" data-etapa-field="dias">-</td>
                    <td class="text-center"><span class="badge badge-secondary" data-etapa-field="estado">-</span></td>
                  </tr>
                  <tr data-etapa="comercial">
                    <td>Circuito comercial</td>
                    <td class="text-center" data-etapa-field="inicio">-</td>
                    <td class="text-center" data-etapa-field="fin">-</td>
                    <td class="text-center" data-etapa-field="dias">-</td>
                    <td class="text-center"><span class="badge badge-secondary" data-etapa-field="estado">-</span></td>
                  </tr>
                  <tr data-etapa="oc">
                    <td>Orden de compra</td>
                    <td class="text-center" data-etapa-field="inicio">-</td>
                    <td class="text-center" data-etapa-field="fin">-</td>
                    <td class="text-center" data-etapa-field="dias">-</td>
                    <td class="text-center"><span class="badge badge-secondary" data-etapa-field="estado">-</span></td>
                  </tr>
                  <tr data-etapa="ejecucion">
                    <td>Ejecuci&oacute;n de obra</td>
                    <td class="text-center" data-etapa-field="inicio">-</td>
                    <td class="text-center" data-etapa-field="fin">-</td>
                    <td class="text-center" data-etapa-field="dias">-</td>
                    <td class="text-center"><span class="badge badge-secondary" data-etapa-field="estado">-</span></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card card-outline card-info mb-3 collapsed-card dashboard-seguimiento-card">
          <div class="card-header py-2">
            <h5 class="card-title mb-0">
              <i class="fas fa-dolly-flatbed mr-2"></i>Materiales
            </h5>
            <div class="card-tools">
              <button type="button" class="btn btn-tool" data-card-widget="collapse" aria-label="Expandir o contraer">
                <i class="fas fa-plus"></i>
              </button>
            </div>
          </div>
          <div class="card-body p-2">
            <div class="table-responsive">
              <table class="table table-bordered table-sm table-hover mb-0">
                <thead class="thead-light">
                  <tr>
                    <th>Material</th>
                    <th class="text-center">Presupuestado</th>
                    <th class="text-center">Solicitado</th>
                    <th class="text-center">Saldo</th>
                    <th class="text-center">Excedido</th>
                    <th class="text-center">%</th>
                    <?php if ($panelConImportes) { ?>
                    <th class="text-center" data-panel-monetario>Importe presupuestado</th>
                    <th class="text-center" data-panel-monetario>Saldo importe</th>
                    <th class="text-center" data-panel-monetario>Excedido importe</th>
                    <?php } ?>
                    <th class="text-center">Estado</th>
                  </tr>
                </thead>
                <tbody id="dashboardSeguimientoMaterialesBody">
                  <tr><td colspan="<?php echo $panelColumnasMateriales; ?>" class="text-center text-muted">Cargando datos...</td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card card-outline card-info mb-3 collapsed-card dashboard-seguimiento-card">
          <div class="card-header py-2">
            <h5 class="card-title mb-0">
              <i class="fas fa-users mr-2"></i>Jornales
            </h5>
            <div class="card-tools">
              <button type="button" class="btn btn-tool" data-card-widget="collapse" aria-label="Expandir o contraer">
                <i class="fas fa-plus"></i>
              </button>
            </div>
          </div>
          <div class="card-body p-2">
            <div id="dashboardSeguimientoJornalesPeriodo" class="small text-muted mb-2 d-none"></div>
            <div id="dashboardSeguimientoJornalesAviso" class="alert alert-warning py-2 px-3 small mb-2 d-none" role="alert"></div>
            <div id="dashboardSeguimientoJornalesTitularidad" class="small text-muted mb-2 d-none"></div>

            <div id="dashboardSeguimientoJornalesResumen" class="mb-2">
              <p class="text-center text-muted mb-0" data-jornales-resumen-aviso role="status">Cargando datos...</p>
              <div class="d-none" data-jornales-resumen-kpis>
                <dl class="dashboard-jornales-kpis dashboard-jornales-kpis--cantidades<?php echo $panelConImportes ? '' : ' dashboard-jornales-kpis--seis'; ?>">
                  <div class="dashboard-jornal-kpi" data-jornal-kpi="presupuestados" data-tono="gris">
                    <dt><i class="fas fa-clipboard-list" aria-hidden="true"></i> Presupuestado</dt>
                    <dd></dd>
                  </div>
                  <div class="dashboard-jornal-kpi" data-jornal-kpi="utilizados" data-tono="gris">
                    <dt><i class="fas fa-calendar-check" aria-hidden="true"></i> Utilizado</dt>
                    <dd></dd>
                  </div>
                  <div class="dashboard-jornal-kpi" data-jornal-kpi="saldo" data-tono="gris">
                    <dt><i class="fas fa-balance-scale" aria-hidden="true"></i> Saldo</dt>
                    <dd></dd>
                  </div>
                  <div class="dashboard-jornal-kpi" data-jornal-kpi="excedido" data-tono="gris">
                    <dt><i class="fas fa-chart-line" aria-hidden="true"></i> Excedido</dt>
                    <dd></dd>
                  </div>
                  <div class="dashboard-jornal-kpi" data-jornal-kpi="consumo" data-tono="gris">
                    <dt><i class="fas fa-percent" aria-hidden="true"></i> Consumo</dt>
                    <dd></dd>
                  </div>
<?php if (!$panelConImportes) { echo $panelTarjetaEstadoJornales . "\n"; } ?>
                </dl>
<?php if ($panelConImportes) { ?>
                <dl class="dashboard-jornales-kpis dashboard-jornales-kpis--importes" data-panel-monetario>
                  <div class="dashboard-jornal-kpi" data-jornal-kpi="importe_presupuestado" data-tono="gris">
                    <dt><i class="fas fa-coins" aria-hidden="true"></i> Importe presupuestado</dt>
                    <dd></dd>
                  </div>
                  <div class="dashboard-jornal-kpi" data-jornal-kpi="saldo_importe" data-tono="gris">
                    <dt><i class="fas fa-coins" aria-hidden="true"></i> Saldo importe</dt>
                    <dd></dd>
                  </div>
                  <div class="dashboard-jornal-kpi" data-jornal-kpi="excedido_importe" data-tono="gris">
                    <dt><i class="fas fa-coins" aria-hidden="true"></i> Excedido importe</dt>
                    <dd></dd>
                  </div>
<?php echo $panelTarjetaEstadoJornales . "\n"; ?>
                </dl>
<?php } ?>
              </div>
            </div>
<?php if ($panelConImportes) { ?>
            <div id="dashboardSeguimientoJornalesValorNota" class="small text-muted mb-2 d-none" data-panel-monetario></div>
<?php } ?>

            <div id="dashboardSeguimientoJornalesPendientes" class="alert alert-warning py-2 px-3 small mb-2 d-none" role="alert"></div>

            <div id="dashboardSeguimientoJornalesAgentesWrap" class="mb-2 d-none">
              <div class="small font-weight-bold text-muted mb-1">Jornales utilizados por agente</div>
              <div class="table-responsive">
                <table class="table table-bordered table-sm table-hover mb-0">
                  <thead class="thead-light">
                    <tr>
                      <th>Agente</th>
                      <th class="text-center">Jornales utilizados</th>
                    </tr>
                  </thead>
                  <tbody id="dashboardSeguimientoJornalesAgentesBody"></tbody>
                </table>
              </div>
            </div>

            <div class="small font-weight-bold text-muted mb-1">Detalle presupuestado</div>
            <div class="table-responsive">
              <table class="table table-bordered table-sm table-hover mb-0">
                <thead class="thead-light">
                  <tr>
                    <th>Jornal</th>
                    <th class="text-center">Personas</th>
                    <th class="text-center">D&iacute;as</th>
                    <th class="text-center">Jornales presupuestados</th>
                    <?php if ($panelConImportes) { ?>
                    <th class="text-center" data-panel-monetario>Importe presupuestado</th>
                    <?php } ?>
                  </tr>
                </thead>
                <tbody id="dashboardSeguimientoJornalesBody">
                  <tr><td colspan="<?php echo $panelColumnasJornales; ?>" class="text-center text-muted">Cargando datos...</td></tr>
                </tbody>
              </table>
            </div>

            <div id="dashboardSeguimientoJornalesNota" class="small text-muted mt-2 d-none"></div>
          </div>
        </div>

        <div class="card card-outline card-warning mb-0 collapsed-card dashboard-seguimiento-card">
          <div class="card-header py-2">
            <h5 class="card-title mb-0">
              <i class="fas fa-clipboard-check mr-2"></i>Adicionales / autorizaciones
            </h5>
            <div class="card-tools">
              <button type="button" class="btn btn-tool" data-card-widget="collapse" aria-label="Expandir o contraer">
                <i class="fas fa-plus"></i>
              </button>
            </div>
          </div>
          <div class="card-body py-2">
            <div id="dashboardSeguimientoAutorizacionesBody" class="d-flex flex-wrap align-items-center">
              <span class="text-muted">Cargando datos...</span>
            </div>
          </div>
        </div>
        <!-- FIN PANEL DE ANALITICA -->
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
      </div>

    </div>
  </div>
</div>
