<?php
// ../01-views/modals/modal_asignar_agentes_seguimiento.php
// Recuperado de v1.7 (commit 732e86a) y adaptado a v2.0 (modelo hibrido): indicador de modo y texto de ayuda.
?>
<!-- Modal: Asignacion de agentes a un Seguimiento (persistencia inmediata, sin boton Guardar) -->
<div class="modal fade" id="modalAsignarAgentesSeguimiento" tabindex="-1" role="dialog" aria-labelledby="modalAsignarAgentesSeguimientoLabel" aria-hidden="true" data-backdrop="static" data-keyboard="false">

  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">

      <div class="modal-header py-3">

          <div>
              <h3 class="modal-title font-weight-bold mb-1" id="modalAsignarAgentesSeguimientoLabel">
                  <i class="fa-solid fa-people-roof mr-2"></i>Asignaci&oacute;n de agentes
              </h3>

              <div class="text-dark font-weight-bold">
                  ID: <span data-agentes-field="id_previsita">-</span>
                  <span class="mx-1">&middot;</span>
                  <span id="agentesSeguimientoModo" class="badge badge-secondary d-none" aria-live="polite"></span>
              </div>
              <div class="small text-muted">
                  Obra: <span data-agentes-field="obra">-</span>
              </div>
          </div>

          <button type="button" class="close ml-auto" data-dismiss="modal" aria-label="Cerrar">
              <span aria-hidden="true">&times;</span>
          </button>

      </div>

      <div class="modal-body">
        <p class="small text-muted mb-2">
          Sin agentes asignados, los jornales se calculan autom&aacute;ticamente. Con agentes asignados, se computan exclusivamente sus jornadas registradas en la obra.
        </p>

        <div id="agentesSeguimientoEstadoCarga" class="small mb-2 d-none"></div>

        <div class="form-group mb-3">
          <select id="agentesSeguimientoSelect" class="form-control" aria-label="Buscar agente por apellido y nombre" disabled>
            <option></option>
          </select>
        </div>

        <div id="agentesSeguimientoVacio" class="text-muted text-center py-3">Sin agentes asignados: modo autom&aacute;tico</div>

        <div id="agentesSeguimientoTablaWrap" class="table-responsive d-none">
          <table class="table table-bordered table-sm table-hover mb-0">
            <thead class="thead-light">
              <tr>
                <th class="text-center" style="width: 90px;">ID</th>
                <th>Apellido y nombre</th>
                <th class="text-center" style="width: 90px;">Acciones</th>
              </tr>
            </thead>
            <tbody id="agentesSeguimientoBody"></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
      </div>

    </div>
  </div>
</div>
