<?php
// ../01-views/modals/modal_asignar_obra_seguimiento.php
?>
<!-- Modal: Asignacion de UNA obra a un Seguimiento (persistencia inmediata, sin boton Guardar) -->
<div class="modal fade" id="modalAsignarObraSeguimiento" tabindex="-1" role="dialog" aria-labelledby="modalAsignarObraSeguimientoLabel" aria-hidden="true" data-backdrop="static" data-keyboard="false">

  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">

      <div class="modal-header py-3">

          <div>
              <h3 class="modal-title font-weight-bold mb-1" id="modalAsignarObraSeguimientoLabel">
                  <i class="fa-solid fa-location-dot mr-2"></i>Asignaci&oacute;n de obra
              </h3>

              <div class="text-dark font-weight-bold">
                  ID: <span data-obra-field="id_previsita">-</span>
              </div>
          </div>

          <button type="button" class="close ml-auto" data-dismiss="modal" aria-label="Cerrar">
              <span aria-hidden="true">&times;</span>
          </button>

      </div>

      <div class="modal-body">
        <div id="obraSeguimientoEstadoCarga" class="small mb-2 d-none"></div>

        <div class="form-group mb-3">
          <select id="obraSeguimientoSelect" class="form-control" aria-label="Buscar obra" disabled>
            <option></option>
          </select>
        </div>

        <div id="obraSeguimientoVacio" class="text-muted text-center py-3">Sin obra seleccionada</div>

        <div id="obraSeguimientoTablaWrap" class="table-responsive d-none">
          <table class="table table-bordered table-sm table-hover mb-0">
            <thead class="thead-light">
              <tr>
                <th class="text-center" style="width: 90px;">ID</th>
                <th>Obra</th>
                <th class="text-center" style="width: 90px;">Acciones</th>
              </tr>
            </thead>
            <tbody id="obraSeguimientoBody"></tbody>
          </table>
        </div>

        <!-- Fecha de finalizacion (opcional): solo con obra asignada; se guarda al cambiarla -->
        <div id="obraSeguimientoFechaWrap" class="form-group mt-3 mb-0 d-none">
          <label for="obraSeguimientoFechaFin" class="font-weight-bold mb-1">Fecha de finalizaci&oacute;n (opcional)</label>
          <input type="date" id="obraSeguimientoFechaFin" class="form-control" style="max-width: 220px;" disabled>
          <small class="form-text text-muted">Si no se especifica una fecha de finalizaci&oacute;n, los jornales se contabilizar&aacute;n hasta la fecha actual.</small>
          <small class="form-text text-muted">Se guarda al elegirla en el calendario, al presionar Enter o al salir del campo.</small>
          <!-- Alto reservado: si el mensaje apareciera al salir del campo, desplazaria el boton Cerrar bajo el cursor -->
          <div id="obraSeguimientoFechaEstado" class="small mt-1" style="min-height: 1.5em;"></div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
      </div>

    </div>
  </div>
</div>
