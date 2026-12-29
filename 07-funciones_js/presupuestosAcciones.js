// presupuestosAcciones.js
$(document).on("click",".v-icon-accion, .v-accion-cancelar, .v-accion-eliminar, .v-accion-ver-todos, .v-accion-estado-comercial, .v-accion-contacto-comercial, .v-accion-orden-compra",function(){
    presupuestoAcciones($(this));
});

function escapeHtmlDocumentoEmitido(valor) {
    return String(valor ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function resolverUrlDocumentoEmitido(item) {
    const ruta = String(item && item.ruta_archivo ? item.ruta_archivo : '').replace(/^\/+/, '');
    if (ruta) {
        return '../' + ruta;
    }

    return String(item && item.url_publica ? item.url_publica : '');
}

function descargarArchivoDocumentoEmitido(url, nombreArchivo) {
    const link = document.createElement('a');
    link.href = url;
    if (nombreArchivo) {
        link.download = nombreArchivo;
    }
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

function normalizarCuerpoMailDocumentoEmitido(valor) {
    return String(valor || '')
        .replace(/\r\n/g, '\n')
        .replace(/\n{2,}/g, '\n')
        .trim();
}

function inicializarTooltipsDocumentosEmitidos() {
    const $modal = $('#modalDocumentosEmitidosPresupuesto');
    const $items = $modal.find('[data-toggle="tooltip"]');

    if (!$items.length) {
        return;
    }

    $items.tooltip('dispose');
    $items.tooltip({
        container: 'body',
        trigger: 'hover',
        boundary: 'window',
        animation: false,
        template: '<div class="tooltip" role="tooltip" style="pointer-events:none;"><div class="arrow"></div><div class="tooltip-inner"></div></div>'
    });
}

function construirHtmlDocumentosEmitidos(items) {
    if (!Array.isArray(items) || !items.length) {
        return `
            <div class="alert alert-light border mb-0">
                <div class="font-weight-bold mb-1">Todavía no hay documentos emitidos</div>
                <div class="text-muted">Cuando generes un documento desde el presupuesto, va a aparecer listado acá.</div>
            </div>
        `;
    }

    const filas = items.map((item) => {
        const documentoNumero = item.numero_documento || item.nombre_base || item.nombre_archivo || ('Documento #' + (item.id_documento_emitido || ''));
        const nombreArchivo = item.nombre_archivo || '';
        const url = resolverUrlDocumentoEmitido(item);
        const archivoDisponible = item.archivo_disponible !== false;
        const claseFila = archivoDisponible ? '' : 'table-warning';
        const leyendaDisponibilidad = archivoDisponible
            ? ''
            : '<div class="text-warning small font-weight-bold">Archivo no disponible en el servidor</div>';
        const estiloAccion = archivoDisponible ? '' : 'style="pointer-events:none;opacity:.35;"';
        const tooltipVer = archivoDisponible ? 'Ver documento' : 'Archivo no disponible';
        const tooltipDescargar = archivoDisponible ? 'Descargar documento' : 'Archivo no disponible';
        const tooltipMail = archivoDisponible ? 'Enviar por mail' : 'Archivo no disponible';
        let envioHtml = '<div class="text-muted">No enviado</div>';

        if (String(item.envio_estado || '').toLowerCase() === 'enviado') {
            envioHtml = `
                <div class="text-primary font-weight-bold">${escapeHtmlDocumentoEmitido(item.envio_label || 'Enviado')}</div>
                <div class="text-muted small">${escapeHtmlDocumentoEmitido(item.ultimo_envio_texto || '')}</div>
            `;
        }

        return `
            <tr class="${claseFila}">
                <td class="text-center align-middle text-danger">
                    <i class="fas fa-file-pdf fa-lg"></i>
                </td>
                <td class="align-middle">
                    <div class="font-weight-bold">${escapeHtmlDocumentoEmitido(documentoNumero)}</div>
                    <div class="text-muted small">${escapeHtmlDocumentoEmitido(nombreArchivo)}</div>
                    ${leyendaDisponibilidad}
                </td>
                <td class="align-middle">${escapeHtmlDocumentoEmitido(item.fecha_texto || '-')}</td>
                <td class="align-middle">${escapeHtmlDocumentoEmitido(item.usuario_nombre || '-')}</td>
                <td class="align-middle">${envioHtml}</td>
                <td class="text-center align-middle">
                    <i class="v-icon-accion p-1 fas fa-eye"
                        data-accion="ver_documento_emitido"
                        data-url="${escapeHtmlDocumentoEmitido(url)}"
                        data-toggle="tooltip"
                        title="${tooltipVer}" ${estiloAccion}></i>
                    <i class="v-icon-accion p-1 fas fa-download"
                        data-accion="descargar_documento_emitido"
                        data-url="${escapeHtmlDocumentoEmitido(url)}"
                        data-nombre="${escapeHtmlDocumentoEmitido(nombreArchivo)}"
                        data-toggle="tooltip"
                        title="${tooltipDescargar}" ${estiloAccion}></i>
                    <i class="v-icon-accion p-1 fas fa-envelope"
                        data-accion="mail_documento_emitido"
                        data-id-documento="${escapeHtmlDocumentoEmitido(item.id_documento_emitido || '')}"
                        data-toggle="tooltip"
                        title="${tooltipMail}" ${estiloAccion}></i>
                </td>
            </tr>
        `;
    }).join('');

    return `
        <div class="table-responsive">
            <table class="table table-sm table-bordered table-hover mb-0">
                <thead>
                    <tr>
                        <th style="width: 6%">PDF</th>
                        <th>Documento</th>
                        <th style="width: 18%">Fecha emisión</th>
                        <th style="width: 22%">Usuario</th>
                        <th style="width: 18%">Envío</th>
                        <th style="width: 14%">Acciones</th>
                    </tr>
                </thead>
                <tbody>${filas}</tbody>
            </table>
        </div>
    `;
}

function cargarDocumentosEmitidosPresupuesto(idPrevisita) {
    $.ajax({
        url: '../03-controller/presupuestos_guardar.php',
        type: 'POST',
        dataType: 'json',
        data: {
            via: 'ajax',
            funcion: 'listarDocumentosEmitidosPresupuesto',
            id_previsita: idPrevisita
        },
        success: function (response) {
            if (!response || response.ok !== true) {
                const mensaje = response && response.msg
                    ? response.msg
                    : 'No se pudieron cargar los documentos emitidos.';

                $('#modalDocumentosEmitidosPresupuestoBody').html(
                    `<div class="alert alert-danger mb-0">${escapeHtmlDocumentoEmitido(mensaje)}</div>`
                );
                return;
            }

            $('#modalDocumentosEmitidosPresupuestoBody').html(
                construirHtmlDocumentosEmitidos(response.items || [])
            );

            inicializarTooltipsDocumentosEmitidos();
        },
        error: function () {
            $('#modalDocumentosEmitidosPresupuestoBody').html(
                '<div class="alert alert-danger mb-0">Ocurrió un error al consultar los documentos emitidos.</div>'
            );
        }
    });
}

function renderAlertasModalEnviarDocumento(html, tipo = 'info') {
    const clase = {
        info: 'alert-info',
        danger: 'alert-danger',
        success: 'alert-success',
        warning: 'alert-warning'
    }[tipo] || 'alert-info';

    $('#modalEnviarDocumentoEmitidoAlertas').html(
        html ? `<div class="alert ${clase} mb-3">${html}</div>` : ''
    );
}

function construirListaAlertasMailDocumento(items) {
    if (!Array.isArray(items) || !items.length) {
        return '';
    }

    return `<ul class="mb-0 pl-3">${items.map((item) => `<li>${escapeHtmlDocumentoEmitido(item)}</li>`).join('')}</ul>`;
}

function mostrarSwalResultadoEnvioDocumento(response) {
    const estadoEnvio = String(response && response.estado_envio ? response.estado_envio : '').toLowerCase();
    const esSimulado = estadoEnvio === 'simulado';
    const mensaje = String(response && response.msg ? response.msg : 'Operación realizada correctamente.');

    if (typeof mostrarMensajeConfirmable === 'function') {
        mostrarMensajeConfirmable(
            escapeHtmlDocumentoEmitido(mensaje),
            esSimulado ? 'AD' : 'EX',
            esSimulado ? 'SIMULACION REGISTRADA' : 'DOCUMENTO ENVIADO',
            'OK'
        );
        return;
    }

    if (!window.Swal || typeof Swal.fire !== 'function') {
        if (estadoEnvio === 'simulado' && typeof mostrarAdvertencia === 'function') {
            mostrarAdvertencia(mensaje, 4);
            return;
        }
        if (typeof mostrarExito === 'function') {
            mostrarExito(mensaje, 4);
        }
        return;
    }

    Swal.fire({
        icon: esSimulado ? 'info' : 'success',
        title: esSimulado
            ? '<H2><STRONG style="color: #000000;">SIMULACIÓN REGISTRADA</STRONG></H2>'
            : '<H2><STRONG style="color: #ffffff;">DOCUMENTO ENVIADO</STRONG></H2>',
        html: `<H5 style="color: ${esSimulado ? '#000000' : '#ffffff'};">${escapeHtmlDocumentoEmitido(mensaje)}</H5>`,
        background: esSimulado ? '#ffc107' : '#28a745',
        iconColor: esSimulado ? '#000000' : '#ffffff',
        showConfirmButton: true,
        confirmButtonText: 'OK',
        confirmButtonColor: esSimulado ? '#d39e00' : '#1e7e34',
        allowOutsideClick: true,
        allowEscapeKey: true
    });
}

function construirHtmlCopiasMailDocumentoEmitido(copias) {
    if (!Array.isArray(copias) || !copias.length) {
        return '<div class="text-muted">No hay copias internas configuradas.</div>';
    }

    return copias.map((item) => `
        <div class="custom-control custom-checkbox mb-2">
            <input
                type="checkbox"
                class="custom-control-input mail-documento-copia"
                id="mail_copia_${escapeHtmlDocumentoEmitido(item.id_copia)}"
                value="${escapeHtmlDocumentoEmitido(item.email || '')}"
                data-tipo="${escapeHtmlDocumentoEmitido(item.tipo || 'cco')}"
                ${item.activo_por_defecto ? 'checked' : ''}
            >
            <label class="custom-control-label" for="mail_copia_${escapeHtmlDocumentoEmitido(item.id_copia)}">
                ${escapeHtmlDocumentoEmitido(item.etiqueta || 'Copia')} <span class="text-muted">(${escapeHtmlDocumentoEmitido((item.tipo || 'cco').toUpperCase())}: ${escapeHtmlDocumentoEmitido(item.email || '')})</span>
            </label>
        </div>
    `).join('');
}

const DocumentoEmitidoAdjuntos = (function () {
    const extensionesPermitidas = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'jpg', 'jpeg', 'png'];
    const maximoBytes = 5 * 1024 * 1024;
    const state = {
        queued: [],
        seq: 0
    };

    function obtenerElementos() {
        return {
            $dropzone: $('#documentoEmitidoAdjuntosDropzone'),
            $input: $('#documentoEmitidoAdjuntosInput'),
            $lista: $('#documentoEmitidoAdjuntosLista'),
            $error: $('#documentoEmitidoAdjuntosError')
        };
    }

    function extensionDesdeNombre(nombre) {
        const partes = String(nombre || '').trim().split('.');
        return partes.length > 1 ? String(partes.pop() || '').toLowerCase() : '';
    }

    function claseIconoAdjuntoDocumentoEmitido(extension) {
        switch (String(extension || '').toLowerCase()) {
            case 'pdf':
                return 'fas fa-file-pdf text-danger';
            case 'doc':
            case 'docx':
                return 'fas fa-file-word text-primary';
            case 'xls':
            case 'xlsx':
                return 'fas fa-file-excel text-success';
            case 'jpg':
            case 'jpeg':
            case 'png':
                return 'fas fa-file-image text-info';
            case 'txt':
                return 'fas fa-file-alt text-secondary';
            default:
                return 'fas fa-file text-muted';
        }
    }

    function tamanoLegibleAdjuntoDocumentoEmitido(bytes) {
        let valor = Number(bytes || 0);
        if (!Number.isFinite(valor) || valor < 0) {
            valor = 0;
        }

        if (valor < 1024) {
            return `${valor} B`;
        }

        valor = valor / 1024;
        if (valor < 1024) {
            return `${valor >= 10 ? valor.toFixed(1) : valor.toFixed(2)} KB`;
        }

        valor = valor / 1024;
        return `${valor >= 10 ? valor.toFixed(1) : valor.toFixed(2)} MB`;
    }

    function mostrarErroresAdjuntosDocumentoEmitido(errores) {
        const { $error } = obtenerElementos();
        if (!$error.length) {
            return;
        }

        $error.empty();
        if (!Array.isArray(errores) || !errores.length) {
            $error.addClass('d-none');
            return;
        }

        errores.forEach((mensaje) => {
            $('<div>').text(mensaje).appendTo($error);
        });
        $error.removeClass('d-none');
    }

    function validarArchivoAdjuntoDocumentoEmitido(file) {
        const nombre = String(file && file.name ? file.name : '').trim();
        if (!nombre) {
            return 'Uno de los archivos no tiene nombre.';
        }

        const extension = extensionDesdeNombre(nombre);
        if (!extension || !extensionesPermitidas.includes(extension)) {
            return `"${nombre}" no tiene un formato permitido.`;
        }

        const size = Number(file && file.size ? file.size : 0);
        if (size <= 0) {
            return `"${nombre}" esta vacio.`;
        }

        if (size > maximoBytes) {
            return `"${nombre}" supera el maximo de 5 MB.`;
        }

        return '';
    }

    function renderizarAdjuntosDocumentoEmitido() {
        const { $lista } = obtenerElementos();
        if (!$lista.length) {
            return;
        }

        $lista.empty();
        state.queued.forEach((item) => {
            const file = item.file;
            const nombre = String(file && file.name ? file.name : 'Archivo');
            const extension = extensionDesdeNombre(nombre);

            const $col = $('<div>').addClass('col-12 col-md-6 mb-2').attr('data-adjunto-id', item.id);
            const $card = $('<div>').addClass('border rounded bg-white p-2 d-flex align-items-center');
            const $icon = $('<i>').addClass(`${claseIconoAdjuntoDocumentoEmitido(extension)} fa-lg mr-2 flex-shrink-0`);
            const $body = $('<div>')
                .addClass('flex-grow-1')
                .css('min-width', '0');
            const $nombre = $('<div>')
                .addClass('font-weight-bold small text-truncate')
                .css({
                    'max-width': '100%',
                    'min-width': '0',
                    'overflow': 'hidden',
                    'text-overflow': 'ellipsis',
                    'white-space': 'nowrap'
                })
                .text(nombre);
            const $meta = $('<div>').addClass('text-muted small').text(tamanoLegibleAdjuntoDocumentoEmitido(file ? file.size : 0));
            const $remove = $('<button>')
                .attr({
                    type: 'button',
                    title: 'Quitar adjunto',
                    'aria-label': `Quitar ${nombre}`
                })
                .addClass('btn btn-link text-danger p-1 ml-2 flex-shrink-0 documento-emitido-adjunto-quitar')
                .data('adjunto-id', item.id)
                .append($('<i>').addClass('fas fa-times'));

            $body.append($nombre, $meta);
            $card.append($icon, $body, $remove);
            $col.append($card);
            $lista.append($col);

            if ($nombre[0] && $nombre[0].scrollWidth > $nombre[0].clientWidth) {
                $nombre.attr('title', nombre);
            } else {
                $nombre.removeAttr('title');
            }
        });
    }

    function agregarArchivosAdjuntosDocumentoEmitido(fileList) {
        const archivos = Array.prototype.slice.call(fileList || []);
        if (!archivos.length) {
            return;
        }

        const errores = [];
        archivos.forEach((file) => {
            const error = validarArchivoAdjuntoDocumentoEmitido(file);
            if (error) {
                errores.push(error);
                return;
            }

            state.seq += 1;
            state.queued.push({
                id: `adjunto_${Date.now()}_${state.seq}`,
                file: file
            });
        });

        renderizarAdjuntosDocumentoEmitido();
        mostrarErroresAdjuntosDocumentoEmitido(errores);
    }

    function resetearAdjuntosDocumentoEmitido() {
        const { $input, $lista, $error, $dropzone } = obtenerElementos();
        state.queued = [];
        state.seq = 0;
        if ($input.length) {
            $input.val('');
        }
        if ($lista.length) {
            $lista.empty();
        }
        if ($error.length) {
            $error.empty().addClass('d-none');
        }
        if ($dropzone.length) {
            $dropzone
                .removeClass('is-dragover')
                .css({ 'border-color': '', 'background-color': '', color: '' });
        }
    }

    function quitarAdjuntoDocumentoEmitido(id) {
        state.queued = state.queued.filter((item) => item.id !== id);
        renderizarAdjuntosDocumentoEmitido();
        mostrarErroresAdjuntosDocumentoEmitido([]);
    }

    function inicializarEventosAdjuntosDocumentoEmitido() {
        $(document)
            .off('change.documentoEmitidoAdjuntos', '#documentoEmitidoAdjuntosInput')
            .on('change.documentoEmitidoAdjuntos', '#documentoEmitidoAdjuntosInput', function () {
                agregarArchivosAdjuntosDocumentoEmitido(this.files || []);
                this.value = '';
            });

        $(document)
            .off('dragenter.documentoEmitidoAdjuntos dragover.documentoEmitidoAdjuntos', '#documentoEmitidoAdjuntosDropzone')
            .on('dragenter.documentoEmitidoAdjuntos dragover.documentoEmitidoAdjuntos', '#documentoEmitidoAdjuntosDropzone', function (event) {
                event.preventDefault();
                event.stopPropagation();

                const originalEvent = event.originalEvent || {};
                if (originalEvent.dataTransfer) {
                    originalEvent.dataTransfer.dropEffect = 'copy';
                }

                $(this)
                    .addClass('is-dragover')
                    .css({ 'border-color': '#2f6fad', 'background-color': '#eef6ff', color: '#2f6fad' });
            });

        $(document)
            .off('dragleave.documentoEmitidoAdjuntos dragend.documentoEmitidoAdjuntos', '#documentoEmitidoAdjuntosDropzone')
            .on('dragleave.documentoEmitidoAdjuntos dragend.documentoEmitidoAdjuntos', '#documentoEmitidoAdjuntosDropzone', function (event) {
                event.preventDefault();
                event.stopPropagation();

                $(this)
                    .removeClass('is-dragover')
                    .css({ 'border-color': '', 'background-color': '', color: '' });
            });

        $(document)
            .off('drop.documentoEmitidoAdjuntos', '#documentoEmitidoAdjuntosDropzone')
            .on('drop.documentoEmitidoAdjuntos', '#documentoEmitidoAdjuntosDropzone', function (event) {
                event.preventDefault();
                event.stopPropagation();

                $(this)
                    .removeClass('is-dragover')
                    .css({ 'border-color': '', 'background-color': '', color: '' });

                const originalEvent = event.originalEvent || {};
                const dataTransfer = originalEvent.dataTransfer || {};
                agregarArchivosAdjuntosDocumentoEmitido(dataTransfer.files || []);
            });

        $(document)
            .off('click.documentoEmitidoAdjuntos', '.documento-emitido-adjunto-quitar')
            .on('click.documentoEmitidoAdjuntos', '.documento-emitido-adjunto-quitar', function () {
                quitarAdjuntoDocumentoEmitido(String($(this).data('adjunto-id') || ''));
            });
    }

    inicializarEventosAdjuntosDocumentoEmitido();

    return {
        getFiles: function () {
            return state.queued.map((item) => item.file);
        },
        appendToFormData: function (formData) {
            if (!formData || typeof formData.append !== 'function') {
                throw new Error('FormData invalido para adjuntos adicionales.');
            }

            state.queued.forEach((item) => {
                if (item && item.file) {
                    formData.append('adjuntos_adicionales[]', item.file, item.file.name);
                }
            });

            return state.queued.length;
        },
        reset: resetearAdjuntosDocumentoEmitido
    };
})();

window.DocumentoEmitidoAdjuntos = DocumentoEmitidoAdjuntos;

function resetearModalEnviarDocumentoEmitido() {
    const form = $('#formEnviarDocumentoEmitidoPresupuesto')[0];
    if (form) {
        form.reset();
    }
    if (window.DocumentoEmitidoAdjuntos && typeof window.DocumentoEmitidoAdjuntos.reset === 'function') {
        window.DocumentoEmitidoAdjuntos.reset();
    }
    $('#mail_id_documento_emitido, #mail_id_presupuesto, #mail_id_previsita').val('');
    $('#modalEnviarDocumentoEmitidoContexto').html('');
    $('#mail_documento_sugerencias').html('<option value="">Seleccionar sugerencia</option>');
    $('#mail_documento_copias').html('<div class="text-muted">Cargando copias configuradas...</div>');
    $('#mail_documento_modo').html('');
    renderAlertasModalEnviarDocumento('');
    $('#btnEnviarDocumentoEmitido').prop('disabled', false);
}

var dashboardSeguimientoXhr = null;
var dashboardSeguimientoSolicitud = 0;

function formatearNumeroDashboardSeguimiento(valor, decimalesMax, decimalesMin) {
    const numero = Number(valor);
    if (valor === null || valor === undefined || !isFinite(numero)) {
        return '-';
    }
    return numero.toLocaleString('es-AR', {
        minimumFractionDigits: decimalesMin || 0,
        maximumFractionDigits: decimalesMax
    });
}

// Importe historico de una linea: "MONEDA 1.234,50"; sin valor real => "—" (nunca 0, NaN ni null).
function formatearImporteDashboardSeguimiento(importe, moneda) {
    if (importe === null || importe === undefined || importe === '' || !isFinite(Number(importe))) {
        return '—';
    }
    return `${moneda ? moneda + ' ' : ''}${formatearNumeroDashboardSeguimiento(importe, 2, 2)}`;
}

function formatearCantidadDashboardSeguimiento(valor, unidad) {
    if (valor === null || valor === undefined) {
        return 'N/D';
    }
    const texto = formatearNumeroDashboardSeguimiento(valor, 4);
    return unidad ? `${texto} ${unidad}` : texto;
}

// Saldo/Excedido: cantidad con unidad; > 0 resaltado (clase de color + negrita), 0 neutro, null => N/D atenuado.
function construirCeldaCantidadResaltadaDashboardSeguimiento(valor, unidad, claseColor) {
    let clase = 'text-right';
    if (valor === null || valor === undefined) {
        clase += ' text-muted';
    } else if (Number(valor) > 0) {
        clase += ` ${claseColor} font-weight-bold`;
    }

    return `<td class="${clase}">${escapeHtmlDocumentoEmitido(formatearCantidadDashboardSeguimiento(valor, unidad))}</td>`;
}

// Saldo/Excedido valorizados: importe > 0 resaltado, 0 neutro; null => "N/D" atenuado (historial
// incompleto) o "—" (sin base historica, p. ej. adicional).
function construirCeldaImporteResaltadoDashboardSeguimiento(importe, moneda, claseColor, sinSolicitado) {
    let clase = 'text-right';
    if (importe === null || importe === undefined) {
        if (sinSolicitado) {
            return `<td class="${clase} text-muted">N/D</td>`;
        }
    } else if (Number(importe) > 0) {
        clase += ` ${claseColor} font-weight-bold`;
    }

    return `<td class="${clase}">${escapeHtmlDocumentoEmitido(formatearImporteDashboardSeguimiento(importe, moneda))}</td>`;
}

function construirCeldaNombreDashboardSeguimiento(nombre, tareaNro) {
    const principal = escapeHtmlDocumentoEmitido(nombre || '-');
    const nro = Number(tareaNro);
    if (!isFinite(nro) || nro <= 0) {
        return principal;
    }

    return `${principal}<br><small class="text-muted">${escapeHtmlDocumentoEmitido(`Tarea ${nro}`)}</small>`;
}

function construirBadgeEstadoMaterialDashboardSeguimiento(estado) {
    const mapa = {
        sin_pedido: ['badge-light border', 'Sin pedido'],
        dentro: ['badge-success', 'Dentro de presupuesto'],
        excedido: ['badge-danger', 'Excedido'],
        adicional: ['badge-secondary', 'Adicional'],
        nd: ['badge-light border', 'N/D']
    };
    const item = mapa[estado] || mapa.nd;
    return `<span class="badge ${item[0]}">${item[1]}</span>`;
}

function resetearModalDashboardSeguimiento() {
    const $modal = $('#modalDashboardSeguimiento');

    dashboardSeguimientoSolicitud++;
    if (dashboardSeguimientoXhr) {
        dashboardSeguimientoXhr.abort();
        dashboardSeguimientoXhr = null;
    }

    $modal.removeData('id');
    $('#modalDashboardSeguimientoContexto [data-dashboard-field="id_previsita"]').text('-');

    ['cliente', 'cuit', 'presupuesto'].forEach(function (campo) {
        $modal.find(`[data-dashboard-field="${campo}"]`).text('-');
    });
    ['inicio', 'dias_transcurridos', 'monto_presupuestado'].forEach(function (kpi) {
        $modal.find(`[data-dashboard-kpi="${kpi}"]`).text('-');
    });
    renderizarCircuitoDashboardSeguimiento({}, '-');
    $('#dashboardSeguimientoMaterialesBody').html(`<tr><td colspan="${columnasTablaDashboardSeguimiento('#dashboardSeguimientoMaterialesBody')}" class="text-center text-muted">Cargando datos...</td></tr>`);
    $('#dashboardSeguimientoJornalesBody').html(`<tr><td colspan="${columnasTablaDashboardSeguimiento('#dashboardSeguimientoJornalesBody')}" class="text-center text-muted">Cargando datos...</td></tr>`);
    resetearJornalesAnaliticaDashboardSeguimiento('Cargando datos...');
    $('#dashboardSeguimientoAutorizacionesBody').html('<span class="text-muted">Cargando datos...</span>');
    $modal.find('.dashboard-seguimiento-nota').remove();

    // Cada apertura vuelve a dejar COLAPSADAS las cards grandes (estado inicial de AdminLTE).
    $modal.find('.dashboard-seguimiento-card').each(function () {
        const $card = $(this);
        $card.children('.card-body, .card-footer').stop(true, true).css('display', '');
        $card.removeClass('collapsing expanding').addClass('collapsed-card');
        $card.find('> .card-header [data-card-widget="collapse"] .fa-minus')
            .removeClass('fa-minus')
            .addClass('fa-plus');
    });
    $('#dashboardSeguimientoEstadoCarga').addClass('d-none').removeClass('text-danger').text('');
}

// v2.1: informacion monetaria del Panel. Solo se muestra si el SERVIDOR lo autoriza en la respuesta
// (visibilidad_monetaria === true) y el marcado contiene los elementos monetarios; ante cualquier otro valor el Panel
// queda en su version operativa (sin importes). Los elementos monetarios se marcan con data-panel-monetario.
function columnasTablaDashboardSeguimiento(selectorCuerpo) {
    const columnas = $(selectorCuerpo).closest('table').find('thead th').length;
    return columnas > 0 ? columnas : 1;
}

function marcadoPanelConImportesDashboardSeguimiento() {
    return $('#modalDashboardSeguimiento [data-panel-monetario]').length > 0;
}

// Deja el modal en su version operativa: tres tarjetas superiores, seis indicadores de Jornales y tablas sin columnas
// monetarias. Elimina los elementos monetarios del DOM (no los oculta). Idempotente.
function convertirModalDashboardSeguimientoAOperativo() {
    const $modal = $('#modalDashboardSeguimiento');
    const $resumen = $('#dashboardSeguimientoJornalesResumen');

    $resumen.find('.dashboard-jornales-kpis--cantidades')
        .addClass('dashboard-jornales-kpis--seis')
        .append($resumen.find('[data-jornal-kpi="estado"]'));
    $modal.find('[data-dashboard-kpi="monto_presupuestado"]').closest('[data-panel-monetario]').remove();
    $modal.find('[data-panel-monetario]').remove();
    $modal.find('.row').has('[data-dashboard-kpi="inicio"]').children('.col-lg-3').removeClass('col-lg-3').addClass('col-lg-4');
    $modal.find('tbody td[colspan]').each(function () {
        $(this).attr('colspan', columnasTablaDashboardSeguimiento($(this).closest('tbody')));
    });
}

function renderizarMaterialesDashboardSeguimiento(materiales, meta, moneda, conImportes) {
    const $body = $('#dashboardSeguimientoMaterialesBody');
    const $contenedor = $body.closest('.table-responsive');
    meta = meta || {};
    let nota = '';

    if (Array.isArray(meta.sin_historial_formal) && meta.sin_historial_formal.length) {
        nota = 'Sin historial formal de pedidos: el seguimiento registra pedidos realizados que no figuran como pedidos confirmados, por lo que el solicitado no es informable (N/D).';
    } else if (Number(meta.pedidos_otro_presupuesto) > 0) {
        nota = 'Existen pedidos confirmados asociados a otro presupuesto que no se consideran en este detalle.';
    } else if (!Number(meta.pedidos_confirmados)) {
        nota = 'Sin pedidos confirmados.';
    }

    $contenedor.siblings('.dashboard-seguimiento-nota').remove();
    if (nota) {
        $contenedor.before($('<div class="small text-muted mb-1 dashboard-seguimiento-nota"></div>').text(nota));
    }

    if (!Array.isArray(materiales) || !materiales.length) {
        $body.html(`<tr><td colspan="${columnasTablaDashboardSeguimiento('#dashboardSeguimientoMaterialesBody')}" class="text-center text-muted">Sin materiales presupuestados</td></tr>`);
        return;
    }

    $body.html(materiales.map(function (fila) {
        const unidad = fila.unidad || '';
        const sinSolicitado = fila.solicitado === null || fila.solicitado === undefined;
        let porcentaje = 'N/A';
        let clasePorcentaje = 'text-center';
        if (sinSolicitado) {
            porcentaje = 'N/D';
        } else if (fila.porcentaje !== null && fila.porcentaje !== undefined) {
            porcentaje = formatearNumeroDashboardSeguimiento(fila.porcentaje, 1) + '%';
            // Resaltado solo por encima de 100% (100% exacto es neutro), sobre el valor numerico original.
            if (Number(fila.porcentaje) > 100) {
                clasePorcentaje += ' text-danger font-weight-bold';
            }
        }

        return `<tr>
            <td>${construirCeldaNombreDashboardSeguimiento(fila.material, fila.tarea_nro)}</td>
            <td class="text-right">${escapeHtmlDocumentoEmitido(formatearCantidadDashboardSeguimiento(fila.presupuestado, unidad))}</td>
            <td class="text-right">${escapeHtmlDocumentoEmitido(formatearCantidadDashboardSeguimiento(fila.solicitado, unidad))}</td>
            ${construirCeldaCantidadResaltadaDashboardSeguimiento(fila.saldo, unidad, 'text-success')}
            ${construirCeldaCantidadResaltadaDashboardSeguimiento(fila.excedido, unidad, 'text-danger')}
            <td class="${clasePorcentaje}">${escapeHtmlDocumentoEmitido(porcentaje)}</td>
            ${conImportes === true ? `<td class="text-right">${escapeHtmlDocumentoEmitido(formatearImporteDashboardSeguimiento(fila.importe_presupuestado, moneda))}</td>
            ${construirCeldaImporteResaltadoDashboardSeguimiento(fila.saldo_importe, moneda, 'text-success', sinSolicitado)}
            ${construirCeldaImporteResaltadoDashboardSeguimiento(fila.excedido_importe, moneda, 'text-danger', sinSolicitado)}` : ''}
            <td class="text-center">${construirBadgeEstadoMaterialDashboardSeguimiento(fila.estado)}</td>
        </tr>`;
    }).join(''));
}

// Etiquetas de estado del calculo de jornales utilizados (el servidor envia solo el codigo).
const DASHBOARD_JORNALES_AVISOS = {
    migracion_pendiente: 'Cálculo no disponible: falta ejecutar la migración de la fecha de finalización.',
    sin_presupuesto: 'Cálculo no disponible: el seguimiento no tiene presupuesto vigente.',
    sin_obra: 'Cálculo no disponible: el seguimiento no tiene una obra asignada.',
    sin_oc: 'Cálculo no disponible: el seguimiento no tiene una Orden de compra histórica que defina su inicio.',
    periodo_invalido: 'Cálculo no disponible: el período es inválido (la fecha de finalización es anterior al inicio).',
    obra_taller: 'Cálculo no disponible: la obra asignada es el taller, que no se computa como obra efectiva.',
    taller_no_configurado: 'Cálculo no disponible: no se pudo identificar la obra del taller en este entorno.',
    sin_registros: 'No se encontraron fichajes en la obra durante el período. El consumo no se puede determinar con los registros disponibles.',
    sin_registros_manual: 'No se encontraron fichajes de los agentes asignados en la obra durante el período. El consumo no se puede determinar con los registros disponibles.',
    sin_jornales: 'Hay fichajes en la obra, pero no hay jornales imputables con las novedades del período.',
    error: 'No se pudieron calcular los jornales utilizados.'
};

const DASHBOARD_JORNALES_MOTIVOS = {
    conflicto_novedades: 'Novedades contradictorias el mismo día',
    multiplicador_inconsistente: 'Novedad sin multiplicador válido',
    fichajes_incompletos: 'Fichajes incompletos',
    fichajes_invalidos: 'Fichajes inválidos',
    superposicion: 'Fichajes superpuestos entre obras',
    jornada_nocturna_no_resoluble: 'Jornada nocturna no resoluble',
    conflicto_entre_seguimientos: 'Conflicto entre seguimientos de la misma obra (no se contabiliza en ninguno)'
};

function formatearFechaIsoDashboardSeguimiento(iso) {
    const partes = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(iso || ''));
    return partes ? `${partes[3]}/${partes[2]}/${partes[1]}` : '';
}

function mostrarAvisoResumenJornalesDashboardSeguimiento(mensaje) {
    const $resumen = $('#dashboardSeguimientoJornalesResumen');
    $resumen.find('[data-jornales-resumen-aviso]').text(mensaje).removeClass('d-none');
    $resumen.find('[data-jornales-resumen-kpis]').addClass('d-none');
    $resumen.find('[data-jornal-kpi]').attr('data-tono', 'gris').find('dd').text('');
    $resumen.find('[data-jornal-kpi="estado"] i')
        .removeClass('fa-check-circle fa-exclamation-circle').addClass('fa-info-circle');
}

function resetearJornalesAnaliticaDashboardSeguimiento(mensajeResumen) {
    $('#dashboardSeguimientoJornalesPeriodo, #dashboardSeguimientoJornalesAviso, #dashboardSeguimientoJornalesTitularidad, #dashboardSeguimientoJornalesValorNota, #dashboardSeguimientoJornalesPendientes, #dashboardSeguimientoJornalesNota')
        .addClass('d-none')
        .text('');
    mostrarAvisoResumenJornalesDashboardSeguimiento(mensajeResumen);
    $('#dashboardSeguimientoJornalesAgentesWrap').addClass('d-none');
    $('#dashboardSeguimientoJornalesAgentesBody').empty();
}

function renderizarResumenJornalesDashboardSeguimiento(analitica, moneda, conImportes) {
    const resumen = analitica.resumen || null;
    const $resumen = $('#dashboardSeguimientoJornalesResumen');
    const $valorNota = $('#dashboardSeguimientoJornalesValorNota');
    if (!resumen) {
        mostrarAvisoResumenJornalesDashboardSeguimiento('Sin presupuesto vigente');
        $valorNota.addClass('d-none').text('');
        return;
    }

    const minimo = resumen.menor_al_minimo || {};
    const disponible = valor => valor !== null && valor !== undefined;
    const cantidad = campo => minimo[campo] ? '< 0,0001' : formatearCantidadDashboardSeguimiento(resumen[campo], '');
    const importe = campo => disponible(resumen[campo]) ? formatearImporteDashboardSeguimiento(resumen[campo], moneda) : 'N/D';
    const tonoInformativo = (campo, tono) => disponible(resumen[campo]) || minimo[campo] ? tono : 'gris';
    const tonoPositivo = (campo, tono) => resumen[campo] > 0 || minimo[campo] ? tono : 'gris';
    const excedido = resumen.estado_consumo === 'excedido';
    const dentro = resumen.estado_consumo === 'dentro';
    let porcentaje = 'N/D';
    let tonoConsumo = 'gris';
    if (disponible(resumen.utilizados)) {
        porcentaje = 'N/A';
        if (disponible(resumen.porcentaje)) {
            porcentaje = formatearNumeroDashboardSeguimiento(resumen.porcentaje, 1) + '%';
            // Un porcentaje redondeado a 100% puede tener un excedente informado por el servidor.
            tonoConsumo = excedido ? 'rojo' : 'gris';
        }
    }

    const indicadores = {
        presupuestados: [cantidad('presupuestados'), tonoInformativo('presupuestados', 'gris-azulado')],
        utilizados: [cantidad('utilizados'), tonoInformativo('utilizados', 'azul')],
        saldo: [cantidad('saldo'), tonoPositivo('saldo', 'verde')],
        excedido: [cantidad('excedido'), tonoPositivo('excedido', 'rojo')],
        consumo: [porcentaje, tonoConsumo],
        ...(conImportes === true ? {
            importe_presupuestado: [importe('importe_presupuestado'), tonoInformativo('importe_presupuestado', 'petroleo')],
            saldo_importe: [importe('saldo_importe'), tonoPositivo('saldo_importe', 'verde')],
            excedido_importe: [importe('excedido_importe'), tonoPositivo('excedido_importe', 'rojo-intenso')]
        } : {}),
        estado: [excedido ? 'Excedido' : (dentro ? 'Dentro del presupuesto' : 'No disponible'), excedido ? 'rojo' : 'gris']
    };
    Object.entries(indicadores).forEach(function ([campo, [valor, tono]]) {
        $resumen.find(`[data-jornal-kpi="${campo}"]`).attr('data-tono', tono).find('dd').text(valor);
    });
    $resumen.find('[data-jornal-kpi="estado"] i')
        .removeClass('fa-info-circle fa-check-circle fa-exclamation-circle')
        .addClass(excedido ? 'fa-exclamation-circle' : (dentro ? 'fa-check-circle' : 'fa-info-circle'));
    $resumen.find('[data-jornales-resumen-aviso]').text('').addClass('d-none');
    $resumen.find('[data-jornales-resumen-kpis]').removeClass('d-none');

    // Los importes llegan calculados del servidor: aqui solo se muestran (solo con autorizacion monetaria).
    if (conImportes !== true) {
        $valorNota.addClass('d-none').text('');
        return;
    }
    const sinValor = resumen.valor_promedio_jornal === null || resumen.valor_promedio_jornal === undefined;
    const valor = sinValor ? 'N/D' : formatearImporteDashboardSeguimiento(resumen.valor_promedio_jornal, moneda);
    $valorNota
        .text(`Valor promedio del jornal presupuestado: ${valor}. Los importes de saldo y excedente son estimaciones a valores del presupuesto; no representan costos salariales reales.`)
        .removeClass('d-none');
}

function renderizarAgentesJornalesDashboardSeguimiento(analitica) {
    const $wrap = $('#dashboardSeguimientoJornalesAgentesWrap');
    const $body = $('#dashboardSeguimientoJornalesAgentesBody');
    const agentes = Array.isArray(analitica.agentes) ? analitica.agentes : [];
    if (!analitica.disponible || !agentes.length) {
        $wrap.addClass('d-none');
        $body.empty();
        return;
    }

    const filas = agentes.map(function (agente) {
        const pendientes = Number(agente.pendientes_cuantificables && agente.pendientes_cuantificables.jornadas || 0)
            + Number(agente.jornadas_indeterminadas || 0);
        const detalle = [`${Number(agente.jornadas_imputadas) || 0} jornada(s) imputada(s)`];
        if (pendientes > 0) {
            detalle.push(`${pendientes} pendiente(s)`);
        }

        return `<tr>
            <td>${escapeHtmlDocumentoEmitido(agente.nombre || '-')}<br><small class="text-muted">${escapeHtmlDocumentoEmitido(detalle.join(' · '))}</small></td>
            <td class="text-right">${agente.utilizados_menor_al_minimo ? '&lt; 0,0001' : escapeHtmlDocumentoEmitido(formatearNumeroDashboardSeguimiento(agente.utilizados, 4))}</td>
        </tr>`;
    });
    filas.push(`<tr class="font-weight-bold bg-light">
        <td>Total</td>
        <td class="text-right">${escapeHtmlDocumentoEmitido(formatearNumeroDashboardSeguimiento(analitica.utilizados, 4))}</td>
    </tr>`);

    $body.html(filas.join(''));
    $wrap.removeClass('d-none');
}

function renderizarPendientesJornalesDashboardSeguimiento(analitica) {
    const $cont = $('#dashboardSeguimientoJornalesPendientes');
    const pendientes = Array.isArray(analitica.pendientes) ? analitica.pendientes : [];
    if (!analitica.disponible || !pendientes.length) {
        $cont.addClass('d-none').empty();
        return;
    }

    const items = pendientes.map(function (p) {
        const partes = [`${Number(p.jornadas) || 0} jornada(s)`];
        if (Number(p.jornales_cuantificables) > 0) {
            partes.push(`${formatearNumeroDashboardSeguimiento(p.jornales_cuantificables, 4)} jornal(es) cuantificable(s)`);
        }
        if (Number(p.jornadas_indeterminadas) > 0) {
            partes.push(`${Number(p.jornadas_indeterminadas)} de valor indeterminado`);
        }
        if (p.motivo === 'conflicto_entre_seguimientos' && Array.isArray(p.seguimientos) && p.seguimientos.length) {
            partes.push(`seguimientos involucrados: ${p.seguimientos.join(', ')}`);
        }

        return `<li><strong>${escapeHtmlDocumentoEmitido(DASHBOARD_JORNALES_MOTIVOS[p.motivo] || p.motivo)}:</strong> ${escapeHtmlDocumentoEmitido(partes.join(' · '))}</li>`;
    });

    $cont.html(`<div class="font-weight-bold mb-1"><i class="fas fa-exclamation-triangle mr-1"></i>Pendientes de imputación</div>
        <ul class="mb-1 pl-3">${items.join('')}</ul>
        <div class="text-muted">Los jornales pendientes no se descuentan del saldo disponible.</div>`).removeClass('d-none');
}

// v2.0: avisos discretos de titularidad entre Seguimientos de la misma obra. No son pendientes de imputacion ni errores:
// jornadas imputadas a otro Seguimiento (prioridad), jornadas sin titular y asignacion manual no disponible.
// Las cantidades corresponden a ESTE Seguimiento: las de distintos Paneles no son acumulables.
function renderizarTitularidadJornalesDashboardSeguimiento(analitica) {
    const $cont = $('#dashboardSeguimientoJornalesTitularidad');
    const titularidad = analitica.titularidad || null;
    const lineas = [];

    if (analitica.asignacion_manual && analitica.asignacion_manual.disponible === false) {
        lineas.push('La asignación manual de agentes requiere ejecutar la migración pendiente: el cálculo funciona en modo automático.');
    }
    if (titularidad) {
        const cedidas = titularidad.cedidas || {};
        if (Number(cedidas.jornadas) > 0) {
            const motivos = [];
            if (Number(cedidas.por_antiguedad) > 0) {
                motivos.push(`por antigüedad: ${Number(cedidas.por_antiguedad)}`);
            }
            if (Number(cedidas.por_asignacion_manual) > 0) {
                motivos.push(`por asignación manual en otro seguimiento: ${Number(cedidas.por_asignacion_manual)}`);
            }
            const ids = Array.isArray(cedidas.seguimientos) && cedidas.seguimientos.length ? ` (seguimientos: ${cedidas.seguimientos.join(', ')})` : '';
            lineas.push(`${Number(cedidas.jornadas)} jornada(s) de esta obra se imputaron a otro seguimiento${ids}; ${motivos.join(' · ')}.`);
        }
        const sinTitular = titularidad.sin_titular || {};
        if (Number(sinTitular.jornadas) > 0) {
            lineas.push(`${Number(sinTitular.jornadas)} jornada(s) de la obra sin titular: ningún seguimiento de la obra tiene asignados a esos agentes. No se imputan ni se cuentan como pendientes; el aviso puede repetirse en otros seguimientos de la misma obra.`);
        }
    }

    if (!lineas.length) {
        $cont.addClass('d-none').empty();
        return;
    }
    $cont.html(lineas.map(function (linea) {
        return `<div><i class="fas fa-info-circle mr-1"></i>${escapeHtmlDocumentoEmitido(linea)}</div>`;
    }).join('')).removeClass('d-none');
}

function renderizarJornalesDashboardSeguimiento(jornales, moneda, analitica, conImportes) {
    const $body = $('#dashboardSeguimientoJornalesBody');
    const lineas = Array.isArray(jornales) ? jornales : [];

    if (!lineas.length) {
        $body.html(`<tr><td colspan="${columnasTablaDashboardSeguimiento('#dashboardSeguimientoJornalesBody')}" class="text-center text-muted">Sin jornales presupuestados</td></tr>`);
    } else {
        const filas = lineas.map(function (fila) {
            return `<tr>
            <td>${construirCeldaNombreDashboardSeguimiento(fila.jornal, fila.tarea_nro)}</td>
            <td class="text-center">${escapeHtmlDocumentoEmitido(formatearNumeroDashboardSeguimiento(fila.personas, 4))}</td>
            <td class="text-center">${escapeHtmlDocumentoEmitido(formatearNumeroDashboardSeguimiento(fila.dias, 0))}</td>
            <td class="text-center">${escapeHtmlDocumentoEmitido(formatearNumeroDashboardSeguimiento(fila.jornales, 4))}</td>
            ${conImportes === true ? `<td class="text-right">${escapeHtmlDocumentoEmitido(formatearImporteDashboardSeguimiento(fila.importe_presupuestado, moneda))}</td>` : ''}
        </tr>`;
        });
        // Fila total: no se suman Personas ni Días (sin significado funcional); el importe solo si es determinable.
        const total = analitica && analitica.presupuestado ? analitica.presupuestado : null;
        if (total) {
            filas.push(`<tr class="font-weight-bold bg-light">
            <td>Total</td>
            <td></td>
            <td></td>
            <td class="text-center">${escapeHtmlDocumentoEmitido(formatearNumeroDashboardSeguimiento(total.jornales, 4))}</td>
            ${conImportes === true ? `<td class="text-right">${escapeHtmlDocumentoEmitido(formatearImporteDashboardSeguimiento(total.importe, moneda))}</td>` : ''}
        </tr>`);
        }
        $body.html(filas.join(''));
    }

    if (!analitica) {
        return;
    }

    // Periodo de contabilizacion (solo si el inicio esta determinado).
    const $periodo = $('#dashboardSeguimientoJornalesPeriodo');
    const periodo = analitica.periodo || {};
    if (periodo.inicio) {
        let texto = `Período de contabilización: ${formatearFechaIsoDashboardSeguimiento(periodo.inicio)} al ${formatearFechaIsoDashboardSeguimiento(periodo.fin)}`;
        texto += periodo.fin_informada ? ' (período cerrado por fecha de finalización)' : ' (hasta la fecha actual)';
        if (analitica.obra && analitica.obra.nombre) {
            texto += ` · Obra: ${analitica.obra.nombre}`;
        }
        if (analitica.modo === 'manual' || analitica.modo === 'automatico') {
            const asignados = Number(analitica.asignacion_manual && analitica.asignacion_manual.agentes_vigentes) || 0;
            texto += analitica.modo === 'manual'
                ? ` · Modo manual (${asignados} agente${asignados === 1 ? '' : 's'} asignado${asignados === 1 ? '' : 's'})`
                : ' · Modo automático';
        }
        $periodo.text(texto).removeClass('d-none');
    } else {
        $periodo.addClass('d-none').text('');
    }

    // Estado del calculo: lo no disponible se informa como atencion, nunca como consumo cero.
    const $aviso = $('#dashboardSeguimientoJornalesAviso');
    const avisoInformativo = analitica.estado === 'sin_registros' || analitica.estado === 'sin_jornales';
    if (!analitica.disponible || avisoInformativo) {
        $aviso.toggleClass('alert-info', avisoInformativo)
            .toggleClass('alert-warning', !avisoInformativo)
            .text((analitica.estado === 'sin_registros' && analitica.modo === 'manual' ? DASHBOARD_JORNALES_AVISOS.sin_registros_manual : DASHBOARD_JORNALES_AVISOS[analitica.estado]) || DASHBOARD_JORNALES_AVISOS.error)
            .removeClass('d-none');
    } else {
        $aviso.addClass('d-none').text('');
    }

    renderizarResumenJornalesDashboardSeguimiento(analitica, moneda, conImportes);
    renderizarAgentesJornalesDashboardSeguimiento(analitica);
    renderizarPendientesJornalesDashboardSeguimiento(analitica);
    renderizarTitularidadJornalesDashboardSeguimiento(analitica);

    const $nota = $('#dashboardSeguimientoJornalesNota');
    if (analitica.disponible) {
        $nota.text(analitica.modo === 'manual'
            ? 'Se computan exclusivamente los agentes asignados manualmente, con los fichajes y novedades correspondientes a la obra y al período de contabilización.'
            : 'Los agentes se identifican automáticamente mediante los fichajes y novedades correspondientes a la obra y al período de contabilización.').removeClass('d-none');
    } else {
        $nota.addClass('d-none').text('');
    }
}

function renderizarAutorizacionesDashboardSeguimiento(aut) {
    const $cont = $('#dashboardSeguimientoAutorizacionesBody');
    const pendientes = Number(aut && aut.pendientes) || 0;
    const autorizadas = Number(aut && aut.autorizadas) || 0;
    const rechazadas = Number(aut && aut.rechazadas) || 0;

    if (!pendientes && !autorizadas && !rechazadas) {
        $cont.html('<span class="text-muted">Sin autorizaciones</span>');
        return;
    }

    const partes = [];
    if (pendientes) {
        partes.push(`<span class="mr-4 my-1"><span class="badge badge-warning mr-1">${pendientes}</span> ${pendientes === 1 ? 'solicitud pendiente' : 'solicitudes pendientes'} <small class="text-muted">(estado actual)</small></span>`);
    }
    if (autorizadas) {
        partes.push(`<span class="mr-4 my-1"><span class="badge badge-success mr-1">${autorizadas}</span> ${autorizadas === 1 ? 'autorizada' : 'autorizadas'}</span>`);
    }
    if (rechazadas) {
        partes.push(`<span class="my-1"><span class="badge badge-danger mr-1">${rechazadas}</span> ${rechazadas === 1 ? 'rechazada' : 'rechazadas'}</span>`);
    }
    $cont.html(partes.join(''));
}

function renderizarCircuitoDashboardSeguimiento(data, vacio = 'N/D') {
    const $modal = $('#modalDashboardSeguimiento');
    const estado = data.identificacion?.estado_actual || {};
    const materiales = data.kpis?.materiales_solicitados || {};
    const etapas = data.etapas || {};
    $modal.find('[data-dashboard-field="estado_actual"]')
        .text(estado.etiqueta || vacio)
        .attr('title', [estado.secundario, estado.motivo].filter(Boolean).join(' · '));
    $modal.find('[data-dashboard-kpi="materiales_solicitados"]')
        .text(materiales.valor === null || materiales.valor === undefined
            ? materiales.estado || vacio : `${formatearNumeroDashboardSeguimiento(materiales.valor, 1)}%`)
        .attr('title', materiales.motivo || '');

    const colores = { 'Finalizada': 'success', 'En curso': 'info', 'Pendiente': 'warning', 'Rechazada': 'danger', 'Cancelada': 'secondary' };
    $modal.find('#dashboardSeguimientoEtapasBody [data-etapa]').each(function () {
        const $fila = $(this);
        const etapa = etapas[$fila.attr('data-etapa')] || {};
        const estadoEtapa = etapa.estado || vacio;
        const fin = formatearFechaIsoDashboardSeguimiento(etapa.fin)
            || (estadoEtapa === 'En curso' && etapa.fin === null ? 'Sin informar' : vacio);
        $fila.attr('title', etapa.motivo || '');
        $fila.find('[data-etapa-field="inicio"]').text(formatearFechaIsoDashboardSeguimiento(etapa.inicio) || vacio);
        $fila.find('[data-etapa-field="fin"]').text(fin);
        $fila.find('[data-etapa-field="dias"]').text(etapa.dias ?? vacio);
        $fila.find('[data-etapa-field="estado"]')
            .removeClass('badge-success badge-info badge-warning badge-danger badge-secondary')
            .addClass(`badge-${colores[estadoEtapa] || 'secondary'}`).text(estadoEtapa);
    });
}

function renderizarDashboardSeguimiento(data, visibilidadMonetaria) {
    const $modal = $('#modalDashboardSeguimiento');
    const ident = data.identificacion || {};
    const kpis = data.kpis || {};
    // Solo el booleano true (comunicado por el servidor) habilita lo monetario, y solo si el marcado lo contiene.
    const conImportes = visibilidadMonetaria === true && marcadoPanelConImportesDashboardSeguimiento();
    if (!conImportes) {
        convertirModalDashboardSeguimientoAOperativo();
    }
    const monto = conImportes ? (kpis.monto_presupuestado || {}) : {};

    $('#modalDashboardSeguimientoContexto [data-dashboard-field="id_previsita"]').text(ident.id_previsita || '-');
    $modal.find('[data-dashboard-field="cliente"]').text(ident.cliente || '-');
    $modal.find('[data-dashboard-field="cuit"]').text(ident.cuit || '-');
    $modal.find('[data-dashboard-field="presupuesto"]').text(ident.presupuesto || '-');

    $modal.find('[data-dashboard-kpi="inicio"]').text(kpis.inicio || '-');
    $modal.find('[data-dashboard-kpi="dias_transcurridos"]').text(
        kpis.dias_transcurridos === null || kpis.dias_transcurridos === undefined
            ? '-'
            : `${kpis.dias_transcurridos} ${Number(kpis.dias_transcurridos) === 1 ? 'día' : 'días'}`
    );
    if (conImportes) {
        $modal.find('[data-dashboard-kpi="monto_presupuestado"]').text(
            monto.valor === null || monto.valor === undefined
                ? '-'
                : `${monto.moneda ? monto.moneda + ' ' : ''}${formatearNumeroDashboardSeguimiento(monto.valor, 2)}`
        );
    }

    renderizarCircuitoDashboardSeguimiento(data);
    renderizarMaterialesDashboardSeguimiento(data.materiales, data.materiales_meta, monto.moneda, conImportes);
    renderizarJornalesDashboardSeguimiento(data.jornales, monto.moneda, data.jornales_analitica, conImportes);
    renderizarAutorizacionesDashboardSeguimiento(data.autorizaciones);
}

function mostrarErrorDashboardSeguimiento(mensaje) {
    renderizarCircuitoDashboardSeguimiento({});
    $('#dashboardSeguimientoEstadoCarga')
        .removeClass('d-none')
        .addClass('text-danger')
        .text(mensaje);
    $('#dashboardSeguimientoMaterialesBody').html(`<tr><td colspan="${columnasTablaDashboardSeguimiento('#dashboardSeguimientoMaterialesBody')}" class="text-center text-muted">-</td></tr>`);
    $('#dashboardSeguimientoJornalesBody').html(`<tr><td colspan="${columnasTablaDashboardSeguimiento('#dashboardSeguimientoJornalesBody')}" class="text-center text-muted">-</td></tr>`);
    resetearJornalesAnaliticaDashboardSeguimiento('-');
    $('#dashboardSeguimientoAutorizacionesBody').html('<span class="text-muted">-</span>');
}

function cargarDashboardSeguimiento(idPrevisita) {
    const solicitud = ++dashboardSeguimientoSolicitud;
    const $estado = $('#dashboardSeguimientoEstadoCarga');
    $estado.removeClass('d-none text-danger').text('Cargando datos...');
    const esVigente = () => solicitud === dashboardSeguimientoSolicitud
        && Number($('#modalDashboardSeguimiento').data('id')) === Number(idPrevisita);

    dashboardSeguimientoXhr = $.ajax({
        url: '../03-controller/presupuestos_guardar.php',
        type: 'POST',
        dataType: 'json',
        data: {
            via: 'ajax',
            funcion: 'obtenerDashboardSeguimiento',
            id_previsita: idPrevisita
        },
        success: function (response) {
            // Descarta respuestas de una apertura anterior.
            if (!esVigente()) {
                return;
            }
            if (!response || response.ok !== true || !response.data) {
                mostrarErrorDashboardSeguimiento('No se pudieron cargar los datos reales del Panel.');
                return;
            }
            $estado.addClass('d-none').text('');
            renderizarDashboardSeguimiento(response.data, response.visibilidad_monetaria);
        },
        error: function (xhr, estado) {
            if (estado === 'abort' || !esVigente()) {
                return;
            }
            mostrarErrorDashboardSeguimiento('No se pudieron cargar los datos reales del Panel.');
        },
        complete: function () {
            if (esVigente()) {
                dashboardSeguimientoXhr = null;
            }
        }
    });
}

function abrirModalDashboardSeguimientoDesdeListado(idPrevisita) {
    resetearModalDashboardSeguimiento();

    $('#modalDashboardSeguimiento')
        .data('id', idPrevisita);

    $('#modalDashboardSeguimientoContexto [data-dashboard-field="id_previsita"]').text(idPrevisita || '-');
    $('#modalDashboardSeguimiento').modal('show');

    if (!idPrevisita || idPrevisita <= 0) {
        mostrarErrorDashboardSeguimiento('No se pudieron cargar los datos reales del Panel.');
        return;
    }

    cargarDashboardSeguimiento(idPrevisita);
}

// === Icono de asignacion de agentes del listado de Seguimiento (v2.0, modelo hibrido) ===
// Gris = modo automatico (sin asignaciones vigentes); verde = modo manual (al menos una). El color no es el unico
// indicador: el tooltip y el modal informan el modo. Sin OC cargada y en modo automatico el icono se quita (no hay nada
// que asignar ni consultar), igual que al renderizar. Actualizacion incremental: invalidate('dom') + draw(false)
// conserva pagina, orden y busqueda; al recargar por filtros el modo vuelve a venir de la BD.
const AGENTES_SEGUIMIENTO_COLOR = { manual: '#288329', automatico: '#6C757D' };
const AGENTES_SEGUIMIENTO_TITULO = {
    manual: 'Asignación de agentes: modo manual',
    automatico: 'Asignación de agentes: modo automático'
};

function actualizarIndicadorAgentesSeguimiento(idPrevisita, modo, ocCargada) {
    const id = Number(idPrevisita);
    if (!id) {
        return;
    }
    const modoNormalizado = modo === 'manual' ? 'manual' : 'automatico';

    const selector = `i[data-accion="asignar_agentes"][data-id="${id}"]`;
    const hayTabla = $.fn.dataTable && $.fn.dataTable.isDataTable('#current_table');
    const tabla = hayTabla ? $('#current_table').DataTable() : null;

    // Con DataTable se buscan los nodos de TODAS las paginas, no solo la visible.
    const $icono = (tabla ? tabla.rows().nodes().to$() : $('#current_table tbody tr')).find(selector).first();
    if (!$icono.length) {
        return;
    }

    const $fila = $icono.closest('tr');
    if ($.fn.tooltip) {
        $icono.tooltip('dispose'); // el tooltip abierto no debe quedar flotando
    }
    if (modoNormalizado === 'automatico' && ocCargada === false) {
        $icono.remove();
    } else {
        $icono
            .css('color', AGENTES_SEGUIMIENTO_COLOR[modoNormalizado])
            .attr('data-modo', modoNormalizado)
            .attr('title', AGENTES_SEGUIMIENTO_TITULO[modoNormalizado]);
        if ($.fn.tooltip) {
            $icono.tooltip();
        }
    }

    if (tabla) {
        tabla.row($fila).invalidate('dom');
        tabla.draw(false);
    }
}

// === Asignacion de agentes a un Seguimiento (persistencia inmediata, sin boton Guardar) ===
// Recuperado de v1.7 (commit 732e86a) y adaptado: modo derivado de las asignaciones vigentes, confirmacion al
// agregar el primer agente / quitar el ultimo (el cambio recalcula todo el periodo) y mensajes de restriccion.
var agentesSeguimientoXhr = null;
var agentesSeguimientoSolicitud = 0;    // solo la ultima solicitud puede actualizar el modal
var agentesSeguimientoOcupado = false;  // evita solicitudes duplicadas (doble clic, latencia)

const AGENTES_SEGUIMIENTO_MENSAJES = {
    primeraAsignacion: 'El Seguimiento pasará a modo manual y se recalcularán los jornales de todo el período considerando exclusivamente los agentes asignados.',
    ultimaBaja: 'El Seguimiento volverá al modo automático y se recalcularán los jornales de todo el período.',
    migracion_pendiente: 'La asignación manual de agentes requiere ejecutar la migración pendiente. Mientras tanto el Seguimiento funciona en modo automático.',
    sin_oc_cargada: 'La Orden de compra no está en estado cargada: no se pueden incorporar agentes. Sí se pueden quitar los asignados.',
    sin_obra: 'El Seguimiento no tiene una obra vinculada: vincule una obra para asignar agentes.',
    sin_obra_con_asignaciones: 'El Seguimiento no tiene una obra vinculada: no se imputan jornales mientras no exista una. Las asignaciones vigentes se conservan y se revalidarán al vincular una obra.'
};

function agentesSeguimientoIdActual() {
    return Number($('#modalAsignarAgentesSeguimiento').data('id')) || 0;
}

function establecerEstadoAgentesSeguimiento(mensaje, esError) {
    const $estado = $('#agentesSeguimientoEstadoCarga');
    $estado.removeClass('text-danger text-muted');
    if (!mensaje) {
        $estado.addClass('d-none').text('');
        return;
    }
    $estado.removeClass('d-none').addClass(esError ? 'text-danger' : 'text-muted').text(mensaje);
}

function renderizarModoAgentesSeguimiento(modo) {
    const $badge = $('#agentesSeguimientoModo');
    if (modo !== 'manual' && modo !== 'automatico') {
        $badge.addClass('d-none').text('');
        return;
    }
    $badge
        .removeClass('d-none badge-secondary badge-success')
        .addClass(modo === 'manual' ? 'badge-success' : 'badge-secondary')
        .text(modo === 'manual' ? 'Modo manual' : 'Modo automático');
}

// Foco del buscador del selector de agentes (solo este modal).
function enfocarBuscadorAgentesSeguimiento() {
    const buscador = $('#modalAsignarAgentesSeguimiento .select2-search__field').get(0);
    if (buscador) {
        buscador.focus();
    }
}

function inicializarSelectAgentesSeguimiento() {
    const $select = $('#agentesSeguimientoSelect');
    if (!$select.length || $select.hasClass('select2-hidden-accessible')) {
        return;
    }

    $select.select2({
        theme: 'bootstrap4',
        language: 'es',
        width: '100%',
        placeholder: 'Buscar por apellido y nombre...',
        dropdownParent: $('#modalAsignarAgentesSeguimiento')
    });

    // Select2 4.0.13 enfoca el buscador antes de que el desplegable este insertado en el modal (dropdownParent) y ese foco
    // se pierde: select2:open se emite con el buscador ya en el DOM. Solo este selector; se registra una unica vez.
    $select.on('select2:open', enfocarBuscadorAgentesSeguimiento);

    $select.on('select2:select', function (evento) {
        asignarAgenteSeguimiento(Number(evento.params.data.id));
    });
}

function resetearModalAgentesSeguimiento() {
    if (agentesSeguimientoXhr) {
        agentesSeguimientoXhr.abort();
        agentesSeguimientoXhr = null;
    }
    agentesSeguimientoSolicitud++;
    agentesSeguimientoOcupado = false;

    const $modal = $('#modalAsignarAgentesSeguimiento');
    $modal.removeData('id').removeData('cantidad');
    $modal.find('[data-agentes-field="id_previsita"]').text('-');
    $modal.find('[data-agentes-field="obra"]').text('-');
    renderizarModoAgentesSeguimiento(null);
    establecerEstadoAgentesSeguimiento('', false);

    $('#agentesSeguimientoSelect').empty().append('<option></option>').val(null).trigger('change').prop('disabled', true);
    $('#agentesSeguimientoBody').empty();
    $('#agentesSeguimientoTablaWrap').addClass('d-none');
    $('#agentesSeguimientoVacio').removeClass('d-none');
}

function renderizarAgentesSeguimiento(data) {
    const asignados = Array.isArray(data.asignados) ? data.asignados : [];
    const seleccionables = Array.isArray(data.seleccionables) ? data.seleccionables : [];
    const motivoSinAlta = data.motivo_sin_alta || null;
    const editable = motivoSinAlta === null;
    const modo = asignados.length > 0 ? 'manual' : 'automatico';

    $('#modalAsignarAgentesSeguimiento').data('cantidad', asignados.length);
    $('#modalAsignarAgentesSeguimiento').find('[data-agentes-field="obra"]').text(data.obra && data.obra.nombre ? data.obra.nombre : 'Sin obra vinculada');
    renderizarModoAgentesSeguimiento(modo);

    // El icono del listado refleja el modo real devuelto por el servidor.
    actualizarIndicadorAgentesSeguimiento(data.id_previsita, modo, data.oc_cargada);

    // Selector: solo agentes elegibles aun no asignados; se limpia para poder elegir otro.
    const $select = $('#agentesSeguimientoSelect');
    $select.empty().append('<option></option>');
    seleccionables.forEach(function (agente) {
        $select.append(new Option(agente.nombre, agente.id_usuario, false, false));
    });
    $select.val(null).trigger('change').prop('disabled', !editable);

    if (!editable) {
        const clave = motivoSinAlta === 'sin_obra' && asignados.length > 0 ? 'sin_obra_con_asignaciones' : motivoSinAlta;
        establecerEstadoAgentesSeguimiento(AGENTES_SEGUIMIENTO_MENSAJES[clave] || '', false);
    } else {
        establecerEstadoAgentesSeguimiento('', false);
    }

    // Tabla de asignados vigentes (se oculta cuando no hay). Las relaciones historicas inactivas no se muestran.
    const $cuerpo = $('#agentesSeguimientoBody');
    if (!asignados.length) {
        $cuerpo.empty();
        $('#agentesSeguimientoTablaWrap').addClass('d-none');
        $('#agentesSeguimientoVacio').removeClass('d-none');
        return;
    }

    $cuerpo.html(asignados.map(function (fila) {
        const inactivo = fila.activo === false ? ' <small class="text-muted">(inactivo)</small>' : '';
        // Quitar se permite aun sin OC cargada (el servidor valida sesion, perfil y relacion).
        const accion = `<i class="v-icon-accion text-danger p-1 fas fa-trash-alt"
                  data-accion="quitar_agente_seguimiento"
                  data-id-usuario="${escapeHtmlDocumentoEmitido(fila.id_usuario)}"
                  data-nombre="${escapeHtmlDocumentoEmitido(fila.nombre)}"
                  title="Quitar agente"></i>`;

        return `<tr>
            <td class="text-center">${escapeHtmlDocumentoEmitido(fila.id_usuario)}</td>
            <td>${escapeHtmlDocumentoEmitido(fila.nombre)}${inactivo}</td>
            <td class="text-center">${accion}</td>
        </tr>`;
    }).join(''));
    $('#agentesSeguimientoVacio').addClass('d-none');
    $('#agentesSeguimientoTablaWrap').removeClass('d-none');
}

// alQuedarObsoleta: para escrituras. No se abortan al cerrar el modal y su respuesta igual se entrega,
// para que el icono del listado no quede desactualizado.
function solicitarAgentesSeguimiento(funcion, idPrevisita, idUsuario, alFinalizar, alQuedarObsoleta) {
    const token = ++agentesSeguimientoSolicitud;
    const datos = { via: 'ajax', funcion: funcion, id_previsita: idPrevisita };
    if (idUsuario) {
        datos.id_usuario = idUsuario;
    }

    // Una respuesta de otra apertura/otro Seguimiento (token o id distintos) se descarta.
    const esVigente = function () {
        return token === agentesSeguimientoSolicitud && agentesSeguimientoIdActual() === Number(idPrevisita);
    };

    const entregar = function (resultado) {
        if (esVigente()) {
            alFinalizar(resultado);
        } else if (alQuedarObsoleta) {
            alQuedarObsoleta(resultado);
        }
    };

    const xhr = $.ajax({
        url: '../03-controller/presupuestos_guardar.php',
        type: 'POST',
        dataType: 'json',
        data: datos,
        success: function (response) {
            if (response && response.ok === true && response.data) {
                entregar({ ok: true, data: response.data });
                return;
            }
            entregar({ ok: false, msg: (response && response.msg) || 'No se pudo completar la operacion.' });
        },
        error: function (respuesta, estado) {
            if (estado === 'abort') {
                return;
            }
            const msg = respuesta && respuesta.responseJSON && respuesta.responseJSON.msg
                ? respuesta.responseJSON.msg
                : 'Error de conexion. Intente nuevamente.';
            entregar({ ok: false, msg: msg });
        },
        complete: function () {
            if (token === agentesSeguimientoSolicitud) {
                agentesSeguimientoXhr = null;
            }
        }
    });
    if (!alQuedarObsoleta) {
        agentesSeguimientoXhr = xhr;
    }
}

// Respuesta de un alta/baja de agente que llego con el modal ya cerrado o en otro Seguimiento.
function resolverEscrituraObsoletaAgentesSeguimiento(idPrevisita) {
    return function (resultado) {
        if (resultado.ok) {
            const asignados = Array.isArray(resultado.data.asignados) ? resultado.data.asignados : [];
            actualizarIndicadorAgentesSeguimiento(idPrevisita, asignados.length > 0 ? 'manual' : 'automatico', resultado.data.oc_cargada);
        } else {
            mostrarError(escapeHtmlDocumentoEmitido(resultado.msg));
        }
        if (agentesSeguimientoIdActual() === idPrevisita) {
            consultarAgentesSeguimiento(idPrevisita);
        }
    };
}

function consultarAgentesSeguimiento(idPrevisita) {
    establecerEstadoAgentesSeguimiento('Cargando agentes...', false);
    $('#agentesSeguimientoSelect').prop('disabled', true);

    solicitarAgentesSeguimiento('seguimientoAgentesObtener', idPrevisita, 0, function (resultado) {
        if (!resultado.ok) {
            establecerEstadoAgentesSeguimiento(resultado.msg, true);
            return;
        }
        establecerEstadoAgentesSeguimiento('', false);
        renderizarAgentesSeguimiento(resultado.data);
    });
}

function enviarAltaAgenteSeguimiento(idPrevisita, idUsuario) {
    agentesSeguimientoOcupado = true;
    $('#agentesSeguimientoSelect').prop('disabled', true);

    solicitarAgentesSeguimiento('seguimientoAgentesAsignar', idPrevisita, idUsuario, function (resultado) {
        agentesSeguimientoOcupado = false;
        if (resultado.ok) {
            establecerEstadoAgentesSeguimiento('', false);
            renderizarAgentesSeguimiento(resultado.data);
            return;
        }
        mostrarError(escapeHtmlDocumentoEmitido(resultado.msg));
        consultarAgentesSeguimiento(idPrevisita);
    }, resolverEscrituraObsoletaAgentesSeguimiento(idPrevisita));
}

function asignarAgenteSeguimiento(idUsuario) {
    const idPrevisita = agentesSeguimientoIdActual();
    if (!idPrevisita || !idUsuario || agentesSeguimientoOcupado) {
        return;
    }

    // Primer agente: el Seguimiento pasa a modo manual y se recalcula TODO el periodo; requiere confirmacion.
    if (Number($('#modalAsignarAgentesSeguimiento').data('cantidad')) === 0) {
        mostrarConfirmacion(
            AGENTES_SEGUIMIENTO_MENSAJES.primeraAsignacion,
            function () {
                // El modal pudo cerrarse o cambiar de Seguimiento mientras estaba la confirmacion.
                if (agentesSeguimientoIdActual() !== idPrevisita || agentesSeguimientoOcupado) {
                    return;
                }
                enviarAltaAgenteSeguimiento(idPrevisita, idUsuario);
            },
            function () {
                $('#agentesSeguimientoSelect').val(null).trigger('change');
            },
            'AD',
            'Asignar',
            'Cancelar'
        );
        return;
    }

    enviarAltaAgenteSeguimiento(idPrevisita, idUsuario);
}

function quitarAgenteSeguimiento(idUsuario, nombre) {
    const idPrevisita = agentesSeguimientoIdActual();
    if (!idPrevisita || !idUsuario || agentesSeguimientoOcupado) {
        return;
    }

    // Ultimo agente: el Seguimiento vuelve a modo automatico y se recalcula TODO el periodo.
    const esUltimo = Number($('#modalAsignarAgentesSeguimiento').data('cantidad')) === 1;
    const mensaje = esUltimo
        ? AGENTES_SEGUIMIENTO_MENSAJES.ultimaBaja
        : `¿Quitar a <strong>${escapeHtmlDocumentoEmitido(nombre || ('#' + idUsuario))}</strong> de este seguimiento?`;

    mostrarConfirmacion(
        mensaje,
        function () {
            // El modal pudo cerrarse o cambiar de Seguimiento mientras estaba la confirmacion.
            if (agentesSeguimientoIdActual() !== idPrevisita || agentesSeguimientoOcupado) {
                return;
            }

            agentesSeguimientoOcupado = true;
            $('#agentesSeguimientoSelect').prop('disabled', true);

            solicitarAgentesSeguimiento('seguimientoAgentesQuitar', idPrevisita, idUsuario, function (resultado) {
                agentesSeguimientoOcupado = false;
                if (resultado.ok) {
                    establecerEstadoAgentesSeguimiento('', false);
                    renderizarAgentesSeguimiento(resultado.data);
                    return;
                }
                mostrarError(escapeHtmlDocumentoEmitido(resultado.msg));
                consultarAgentesSeguimiento(idPrevisita);
            }, resolverEscrituraObsoletaAgentesSeguimiento(idPrevisita));
        },
        function () {},
        'AD',
        'Quitar',
        'Cancelar'
    );
}

function abrirModalAsignarAgentesSeguimientoDesdeListado(idPrevisita) {
    const $modal = $('#modalAsignarAgentesSeguimiento');
    if (!$modal.length) {
        return;
    }

    inicializarSelectAgentesSeguimiento();
    resetearModalAgentesSeguimiento();

    $modal.data('id', idPrevisita);
    $modal.find('[data-agentes-field="id_previsita"]').text(idPrevisita || '-');
    $modal.modal('show');

    if (!idPrevisita || idPrevisita <= 0) {
        establecerEstadoAgentesSeguimiento('No se pudieron cargar los agentes.', true);
        return;
    }

    consultarAgentesSeguimiento(idPrevisita);
}

// Cerrar el modal descarta solicitudes en vuelo y limpia el estado (otro Seguimiento no hereda datos).
$(document).on('hidden.bs.modal', '#modalAsignarAgentesSeguimiento', resetearModalAgentesSeguimiento);

// Bootstrap enfoca el modal al terminar el fundido (shown.bs.modal): si el desplegable ya se abrio durante la animacion,
// el foco vuelve al buscador.
$(document).on('shown.bs.modal', '#modalAsignarAgentesSeguimiento', function () {
    const $select = $('#agentesSeguimientoSelect');
    if ($select.hasClass('select2-hidden-accessible') && $select.select2('isOpen')) {
        enfocarBuscadorAgentesSeguimiento();
    }
});

// === Icono de asignacion de obra del listado de Seguimiento ===
// Verde = hay asignacion persistida (segun la respuesta del servidor); amarillo = sin asignacion y se puede
// dar de alta (OC cargada). Sin OC cargada y sin asignacion el icono se quita, igual que al renderizar.
// Actualizacion incremental: mismo patron que actualizarEstadoPresupuestoListado (invalidate('dom') + draw(false)),
// que conserva pagina, orden y busqueda. Al recargar por filtros el color vuelve a venir de la BD.
function actualizarIndicadorObraSeguimiento(idPrevisita, hayAsignacion, ocCargada) {
    const id = Number(idPrevisita);
    if (!id) {
        return;
    }

    const selector = `i[data-accion="asignar_obra"][data-id="${id}"]`;
    const hayTabla = $.fn.dataTable && $.fn.dataTable.isDataTable('#current_table');
    const tabla = hayTabla ? $('#current_table').DataTable() : null;

    // Con DataTable se buscan los nodos de TODAS las paginas, no solo la visible.
    const $icono = (tabla ? tabla.rows().nodes().to$() : $('#current_table tbody tr')).find(selector).first();
    if (!$icono.length) {
        return;
    }

    const $fila = $icono.closest('tr');
    if (!hayAsignacion && ocCargada === false) {
        if ($.fn.tooltip) {
            $icono.tooltip('dispose'); // el tooltip abierto no debe quedar flotando
        }
        $icono.remove();
    } else {
        $icono.removeClass('text-success text-warning').addClass(hayAsignacion ? 'text-success' : 'text-warning');
    }

    if (tabla) {
        tabla.row($fila).invalidate('dom');
        tabla.draw(false);
    }
}

// === Asignacion de UNA obra a un Seguimiento (persistencia inmediata, sin boton Guardar) ===
var obraSeguimientoXhr = null;
var obraSeguimientoSolicitud = 0;    // solo la ultima solicitud puede actualizar el modal
var obraSeguimientoOcupado = false;  // evita solicitudes duplicadas (doble clic, latencia)
var obraSeguimientoFechaPersistida = ''; // ultimo valor confirmado por el servidor (para no reenviar lo mismo)
var obraSeguimientoFechaTecleando = false; // se uso el teclado: el valor no es definitivo hasta Enter o salir

function obraSeguimientoIdActual() {
    return Number($('#modalAsignarObraSeguimiento').data('id')) || 0;
}

function establecerEstadoObraSeguimiento(mensaje, esError) {
    const $estado = $('#obraSeguimientoEstadoCarga');
    $estado.removeClass('text-danger text-muted');
    if (!mensaje) {
        $estado.addClass('d-none').text('');
        return;
    }
    $estado.removeClass('d-none').addClass(esError ? 'text-danger' : 'text-muted').text(mensaje);
}

// Mensaje junto al campo de fecha de finalizacion (confirmacion o error), sin tocar el estado general del modal.
// El contenedor no se oculta (conserva su alto) para no mover los botones cuando aparece el mensaje.
function establecerEstadoFechaObraSeguimiento(mensaje, esError) {
    const $estado = $('#obraSeguimientoFechaEstado');
    $estado.removeClass('text-danger text-success');
    if (!mensaje) {
        $estado.text('');
        return;
    }
    $estado.addClass(esError ? 'text-danger' : 'text-success').text(mensaje);
}

function inicializarSelectObraSeguimiento() {
    const $select = $('#obraSeguimientoSelect');
    if (!$select.length || $select.hasClass('select2-hidden-accessible')) {
        return;
    }

    $select.select2({
        theme: 'bootstrap4',
        language: 'es',
        width: '100%',
        placeholder: 'Buscar obra...',
        dropdownParent: $('#modalAsignarObraSeguimiento')
    });

    $select.on('select2:select', function (evento) {
        asignarObraSeguimiento(Number(evento.params.data.id));
    });
}

function resetearModalObraSeguimiento() {
    if (obraSeguimientoXhr) {
        obraSeguimientoXhr.abort();
        obraSeguimientoXhr = null;
    }
    obraSeguimientoSolicitud++;
    obraSeguimientoOcupado = false;

    const $modal = $('#modalAsignarObraSeguimiento');
    $modal.removeData('id');
    $modal.find('[data-obra-field="id_previsita"]').text('-');
    establecerEstadoObraSeguimiento('', false);

    $('#obraSeguimientoSelect').empty().append('<option></option>').val(null).trigger('change').prop('disabled', true);
    $('#obraSeguimientoBody').empty();
    $('#obraSeguimientoTablaWrap').addClass('d-none');
    $('#obraSeguimientoVacio').removeClass('d-none');

    obraSeguimientoFechaPersistida = '';
    obraSeguimientoFechaTecleando = false;
    $('#obraSeguimientoFechaWrap').addClass('d-none');
    $('#obraSeguimientoFechaFin').val('').removeAttr('min max').prop('disabled', true);
    establecerEstadoFechaObraSeguimiento('', false);
}

// Fecha de finalizacion: visible solo con obra asignada; el valor mostrado es siempre el persistido por el servidor.
function renderizarFechaFinalizacionObraSeguimiento(data) {
    const obra = data.obra || null;
    const $wrap = $('#obraSeguimientoFechaWrap');
    const $input = $('#obraSeguimientoFechaFin');

    if (!obra) {
        obraSeguimientoFechaPersistida = '';
        $wrap.addClass('d-none');
        $input.val('').removeAttr('min max').prop('disabled', true);
        establecerEstadoFechaObraSeguimiento('', false);
        return;
    }

    const disponible = data.fecha_finalizacion_disponible === true;
    obraSeguimientoFechaPersistida = obra.fecha_finalizacion || '';

    $input.val(obraSeguimientoFechaPersistida);
    // Limites: no anterior al inicio (primera OC historica) ni posterior a hoy. El servidor los revalida.
    if (data.fecha_inicio) {
        $input.attr('min', data.fecha_inicio);
    } else {
        $input.removeAttr('min');
    }
    if (data.fecha_hoy) {
        $input.attr('max', data.fecha_hoy);
    } else {
        $input.removeAttr('max');
    }
    // La fecha de finalizacion se administra aun sin OC cargada (cierre de la vinculacion existente).
    $input.prop('disabled', !disponible || obraSeguimientoOcupado);
    $wrap.removeClass('d-none');

    if (!disponible) {
        establecerEstadoFechaObraSeguimiento('Migraci\u00f3n pendiente: todav\u00eda no se puede informar la fecha de finalizaci\u00f3n.', true);
    } else if (!data.fecha_inicio) {
        establecerEstadoFechaObraSeguimiento('El seguimiento no tiene una Orden de compra hist\u00f3rica que defina su inicio.', true);
        $input.prop('disabled', true);
    } else {
        establecerEstadoFechaObraSeguimiento('', false);
    }
}

function renderizarObraSeguimiento(data) {
    const obra = data.obra || null;
    const seleccionables = Array.isArray(data.seleccionables) ? data.seleccionables : [];
    const editable = data.oc_cargada === true;

    // El color del icono del listado refleja el estado real devuelto por el servidor.
    actualizarIndicadorObraSeguimiento(data.id_previsita, obra !== null, data.oc_cargada);
    renderizarFechaFinalizacionObraSeguimiento(data);

    // Selector: solo habilitado sin obra asignada (una unica obra por Seguimiento).
    const $select = $('#obraSeguimientoSelect');
    $select.empty().append('<option></option>');
    seleccionables.forEach(function (item) {
        $select.append(new Option(item.nombre, item.id_obra, false, false));
    });
    $select.val(null).trigger('change').prop('disabled', !editable || obra !== null);

    if (!editable) {
        establecerEstadoObraSeguimiento(obra
            ? 'La Orden de compra no est\u00e1 en estado cargada: no se puede asignar otra obra. S\u00ed se puede desvincular la actual o informar la fecha de finalizaci\u00f3n.'
            : 'La Orden de compra no est\u00e1 en estado cargada: no se puede asignar una obra.', false);
    }

    const $cuerpo = $('#obraSeguimientoBody');
    if (!obra) {
        $cuerpo.empty();
        $('#obraSeguimientoTablaWrap').addClass('d-none');
        $('#obraSeguimientoVacio').removeClass('d-none');
        return;
    }

    // La obra asignada se conserva aunque cambie en el modulo Obras: se informa su situacion actual.
    const situacion = obra.eliminada === true ? 'eliminada' : (obra.estado || '');
    const aviso = obra.disponible === false && situacion
        ? ` <small class="text-muted">(${escapeHtmlDocumentoEmitido(situacion)})</small>`
        : '';
    const accion = `<i class="v-icon-accion text-danger p-1 fas fa-trash-alt"
              data-accion="quitar_obra_seguimiento"
              data-id-obra="${escapeHtmlDocumentoEmitido(obra.id_obra)}"
              data-nombre="${escapeHtmlDocumentoEmitido(obra.nombre)}"
              title="Quitar obra"></i>`;

    $cuerpo.html(`<tr>
        <td class="text-center">${escapeHtmlDocumentoEmitido(obra.id_obra)}</td>
        <td>${escapeHtmlDocumentoEmitido(obra.nombre)}${aviso}</td>
        <td class="text-center">${accion}</td>
    </tr>`);
    $('#obraSeguimientoVacio').addClass('d-none');
    $('#obraSeguimientoTablaWrap').removeClass('d-none');
}

// alQuedarObsoleta: solo para escrituras que no deben perderse al cerrar el modal. Esas solicitudes no se
// abortan y, si la respuesta llega cuando el modal ya cambio, se entrega por ahi en vez de descartarse.
function solicitarObraSeguimiento(funcion, idPrevisita, idObra, alFinalizar, extra, alQuedarObsoleta) {
    const token = ++obraSeguimientoSolicitud;
    const datos = Object.assign({ via: 'ajax', funcion: funcion, id_previsita: idPrevisita }, extra || {});
    if (idObra) {
        datos.id_obra = idObra;
    }

    // Una respuesta de otra apertura/otro Seguimiento (token o id distintos) se descarta.
    const esVigente = function () {
        return token === obraSeguimientoSolicitud && obraSeguimientoIdActual() === Number(idPrevisita);
    };

    const entregar = function (resultado) {
        if (esVigente()) {
            alFinalizar(resultado);
        } else if (alQuedarObsoleta) {
            alQuedarObsoleta(resultado);
        }
    };

    const xhr = $.ajax({
        url: '../03-controller/presupuestos_guardar.php',
        type: 'POST',
        dataType: 'json',
        data: datos,
        success: function (response) {
            if (response && response.ok === true && response.data) {
                entregar({ ok: true, data: response.data });
                return;
            }
            entregar({ ok: false, msg: (response && response.msg) || 'No se pudo completar la operacion.' });
        },
        error: function (respuesta, estado) {
            if (estado === 'abort') {
                return;
            }
            const msg = respuesta && respuesta.responseJSON && respuesta.responseJSON.msg
                ? respuesta.responseJSON.msg
                : 'Error de conexion. Intente nuevamente.';
            entregar({ ok: false, msg: msg });
        },
        complete: function () {
            if (token === obraSeguimientoSolicitud) {
                obraSeguimientoXhr = null;
            }
        }
    });
    if (!alQuedarObsoleta) {
        obraSeguimientoXhr = xhr;
    }
}

function consultarObraSeguimiento(idPrevisita, alRenderizar) {
    establecerEstadoObraSeguimiento('Cargando obra...', false);
    $('#obraSeguimientoSelect').prop('disabled', true);

    solicitarObraSeguimiento('seguimientoObraObtener', idPrevisita, 0, function (resultado) {
        if (!resultado.ok) {
            establecerEstadoObraSeguimiento(resultado.msg, true);
            return;
        }
        establecerEstadoObraSeguimiento('', false);
        renderizarObraSeguimiento(resultado.data);
        if (typeof alRenderizar === 'function') {
            alRenderizar();
        }
    });
}

// Persistencia automatica de la fecha de finalizacion al terminar de editar (vacia = borrar y volver a hoy).
// Un cambio hecho con el teclado no es definitivo (el navegador emite "change" con cada digito): se confirma
// con Enter o al salir del campo. Un cambio sin teclado (calendario nativo) se guarda en el momento.
function confirmarFechaFinalizacionObraSeguimiento(opciones) {
    const idPrevisita = obraSeguimientoIdActual();
    const $input = $('#obraSeguimientoFechaFin');
    // Ocupado/deshabilitado evita el envio doble (Enter seguido de perder el foco, cierre del modal).
    if (!idPrevisita || obraSeguimientoOcupado || !$input.length || $input.prop('disabled')) {
        return;
    }

    const entrada = $input.get(0);
    const fecha = String($input.val() || '');
    // Fecha a medio escribir o inexistente (badInput): ni se guarda ni se toma como borrado.
    if (!fecha && entrada.validity && entrada.validity.badInput) {
        if (!(opciones && opciones.conservarEscritura)) {
            obraSeguimientoFechaTecleando = false;
            $input.val('').val(obraSeguimientoFechaPersistida);
        }
        establecerEstadoFechaObraSeguimiento('La fecha est\u00e1 incompleta o no existe: no se guard\u00f3.', true);
        return;
    }

    obraSeguimientoFechaTecleando = false;
    if (fecha === obraSeguimientoFechaPersistida) {
        establecerEstadoFechaObraSeguimiento('', false);
        return;
    }
    guardarFechaFinalizacionObraSeguimiento(idPrevisita, fecha);
}

function guardarFechaFinalizacionObraSeguimiento(idPrevisita, fecha) {
    obraSeguimientoOcupado = true;
    $('#obraSeguimientoFechaFin').prop('disabled', true);
    $('#obraSeguimientoSelect').prop('disabled', true);
    establecerEstadoFechaObraSeguimiento('Guardando...', false);

    solicitarObraSeguimiento('seguimientoObraActualizarFecha', idPrevisita, 0, function (resultado) {
        obraSeguimientoOcupado = false;
        if (resultado.ok) {
            renderizarObraSeguimiento(resultado.data);
            establecerEstadoFechaObraSeguimiento('Fecha de finalizaci\u00f3n guardada.', false);
            return;
        }
        // Ante un error se recupera el valor realmente persistido y se informa el motivo.
        consultarObraSeguimiento(idPrevisita, function () {
            establecerEstadoFechaObraSeguimiento(resultado.msg, true);
        });
    }, { fecha_finalizacion: fecha }, function (resultado) {
        // El modal se cerro (o cambio) antes de la respuesta: el resultado se informa igual.
        if (!resultado.ok) {
            mostrarError(escapeHtmlDocumentoEmitido(
                'No se pudo guardar la fecha de finalizaci\u00f3n del seguimiento ' + idPrevisita + ': ' + resultado.msg
            ), 6);
        }
        // Si se reabrio el mismo Seguimiento, se vuelve a leer para no mostrar el valor anterior.
        if (obraSeguimientoIdActual() === idPrevisita) {
            consultarObraSeguimiento(idPrevisita);
        }
    });
}

$(document)
    .on('focus pointerdown', '#obraSeguimientoFechaFin', function () {
        obraSeguimientoFechaTecleando = false;
    })
    .on('keydown', '#obraSeguimientoFechaFin', function (evento) {
        if (evento.key === 'Enter') {
            evento.preventDefault();
            confirmarFechaFinalizacionObraSeguimiento({ conservarEscritura: true });
            return;
        }
        if (['Tab', 'Escape', 'Shift'].indexOf(evento.key) === -1) {
            obraSeguimientoFechaTecleando = true;
        }
    })
    .on('change', '#obraSeguimientoFechaFin', function () {
        if (!obraSeguimientoFechaTecleando) {
            confirmarFechaFinalizacionObraSeguimiento();
        }
    })
    .on('blur', '#obraSeguimientoFechaFin', function () {
        // Si el campo sigue siendo el activo, lo que perdio el foco es la ventana: la edicion no termino.
        if (document.activeElement !== this) {
            confirmarFechaFinalizacionObraSeguimiento();
        }
    });
// Cerrar el modal confirma una edicion valida pendiente (no todos los navegadores quitan el foco al hacer clic).
$(document).on('hide.bs.modal', '#modalAsignarObraSeguimiento', function () {
    confirmarFechaFinalizacionObraSeguimiento();
});

// Respuesta de un alta/baja de obra que llego con el modal ya cerrado o en otro Seguimiento.
function resolverEscrituraObsoletaObraSeguimiento(idPrevisita) {
    return function (resultado) {
        if (resultado.ok) {
            actualizarIndicadorObraSeguimiento(idPrevisita, !!resultado.data.obra, resultado.data.oc_cargada);
        } else {
            mostrarError(escapeHtmlDocumentoEmitido(resultado.msg));
        }
        if (obraSeguimientoIdActual() === idPrevisita) {
            consultarObraSeguimiento(idPrevisita);
        }
    };
}

function asignarObraSeguimiento(idObra) {
    const idPrevisita = obraSeguimientoIdActual();
    if (!idPrevisita || !idObra || obraSeguimientoOcupado) {
        return;
    }

    obraSeguimientoOcupado = true;
    $('#obraSeguimientoSelect').prop('disabled', true);

    solicitarObraSeguimiento('seguimientoObraAsignar', idPrevisita, idObra, function (resultado) {
        obraSeguimientoOcupado = false;
        if (resultado.ok) {
            establecerEstadoObraSeguimiento('', false);
            renderizarObraSeguimiento(resultado.data);
            return;
        }
        mostrarError(escapeHtmlDocumentoEmitido(resultado.msg));
        consultarObraSeguimiento(idPrevisita);
    }, null, resolverEscrituraObsoletaObraSeguimiento(idPrevisita));
}

function quitarObraSeguimiento(idObra, nombre) {
    const idPrevisita = obraSeguimientoIdActual();
    if (!idPrevisita || !idObra || obraSeguimientoOcupado) {
        return;
    }

    mostrarConfirmacion(
        `¿Quitar la obra <strong>${escapeHtmlDocumentoEmitido(nombre || ('#' + idObra))}</strong> de este seguimiento?`,
        function () {
            // El modal pudo cerrarse o cambiar de Seguimiento mientras estaba la confirmacion.
            if (obraSeguimientoIdActual() !== idPrevisita || obraSeguimientoOcupado) {
                return;
            }

            obraSeguimientoOcupado = true;
            $('#obraSeguimientoSelect').prop('disabled', true);

            solicitarObraSeguimiento('seguimientoObraQuitar', idPrevisita, idObra, function (resultado) {
                obraSeguimientoOcupado = false;
                if (resultado.ok) {
                    establecerEstadoObraSeguimiento('', false);
                    renderizarObraSeguimiento(resultado.data);
                    return;
                }
                mostrarError(escapeHtmlDocumentoEmitido(resultado.msg));
                consultarObraSeguimiento(idPrevisita);
            }, null, resolverEscrituraObsoletaObraSeguimiento(idPrevisita));
        },
        function () {},
        'AD',
        'Quitar',
        'Cancelar'
    );
}

function abrirModalAsignarObraSeguimientoDesdeListado(idPrevisita) {
    const $modal = $('#modalAsignarObraSeguimiento');
    if (!$modal.length) {
        return;
    }

    inicializarSelectObraSeguimiento();
    resetearModalObraSeguimiento();

    $modal.data('id', idPrevisita);
    $modal.find('[data-obra-field="id_previsita"]').text(idPrevisita || '-');
    $modal.modal('show');

    if (!idPrevisita || idPrevisita <= 0) {
        establecerEstadoObraSeguimiento('No se pudo cargar la obra.', true);
        return;
    }

    consultarObraSeguimiento(idPrevisita);
}

// Cerrar el modal descarta solicitudes en vuelo y limpia el estado (otro Seguimiento no hereda datos).
$(document).on('hidden.bs.modal', '#modalAsignarObraSeguimiento', resetearModalObraSeguimiento);

function construirHtmlAccionesHistorialPresupuesto(acciones, idPrevisita, idPresupuesto) {
    if (!Array.isArray(acciones) || !acciones.length) {
        return '';
    }

    return acciones.map((accion, index) => `
        <span class="d-inline-flex align-items-center ${index > 0 ? 'ml-3' : ''}">
            ${index > 0 ? '<span class="text-muted mr-3">|</span>' : ''}
            <span
                class="v-accion-estado-comercial font-weight-bold ${escapeHtmlDocumentoEmitido(accion.text_class || 'text-dark')}"
                data-accion="${escapeHtmlDocumentoEmitido(accion.action_handler || 'estado_comercial_presupuesto')}"
                data-id="${escapeHtmlDocumentoEmitido(idPrevisita)}"
                data-id-presupuesto="${escapeHtmlDocumentoEmitido(idPresupuesto || '')}"
                data-estado-comercial="${escapeHtmlDocumentoEmitido(accion.accion || '')}"
                data-confirm-title="${escapeHtmlDocumentoEmitido(accion.confirm_title || 'Actualizar estado comercial')}"
                data-confirm-text="${escapeHtmlDocumentoEmitido(accion.confirm_text || 'Se va a registrar un nuevo evento comercial para este presupuesto.')}"
                style="cursor:pointer;"
            >
                <i class="v-icon-accion ${escapeHtmlDocumentoEmitido(accion.icon || 'fas fa-check')} mr-1"></i>${escapeHtmlDocumentoEmitido(accion.label || accion.accion || 'Accion')}
            </span>
        </span>
    `).join('');
}

function construirHtmlAccionesContactoHistorialPresupuesto(acciones, idPrevisita, idPresupuesto) {
    if (!Array.isArray(acciones) || !acciones.length) {
        return '';
    }

    return acciones.map((accion, index) => `
        <span class="d-inline-flex align-items-center ${index > 0 ? 'ml-3' : ''}">
            ${index > 0 ? '<span class="text-muted mr-3">|</span>' : ''}
            <span
                class="v-accion-contacto-comercial font-weight-bold text-dark"
                data-accion="contacto_comercial_presupuesto"
                data-id="${escapeHtmlDocumentoEmitido(idPrevisita)}"
                data-id-presupuesto="${escapeHtmlDocumentoEmitido(idPresupuesto || '')}"
                data-estado-comercial="${escapeHtmlDocumentoEmitido(accion.accion || '')}"
                data-confirm-title="${escapeHtmlDocumentoEmitido(accion.confirm_title || 'Registrar contacto comercial')}"
                data-confirm-text="${escapeHtmlDocumentoEmitido(accion.confirm_text || 'Se va a registrar un nuevo contacto comercial sobre este presupuesto.')}"
                style="cursor:pointer;"
            >
                <i class="v-icon-accion ${escapeHtmlDocumentoEmitido(accion.icon || 'fas fa-comment-alt')} mr-1"></i>${escapeHtmlDocumentoEmitido(accion.label || accion.accion || 'Accion')}
            </span>
        </span>
    `).join('');
}

function construirHtmlComentariosHistorialPresupuesto(comentarios) {
    const texto = String(comentarios || '').trim();

    if (!texto) {
        return '<span class="text-muted">-</span>';
    }

    return `<div class="text-break small" style="white-space: pre-wrap; min-width: 260px;">${escapeHtmlDocumentoEmitido(texto)}</div>`;
}

function construirHtmlDocumentoHistorialPresupuesto(item) {
    const numero = String(item && item.documento_numero ? item.documento_numero : '').trim();
    const nombre = String(item && item.documento_nombre_archivo ? item.documento_nombre_archivo : '').trim();
    const documento = numero || nombre;

    if (!documento) {
        return '';
    }

    if (item && item.documento_antiguo_enviado) {
        return `
            <div class="small text-danger font-weight-bold mt-1">
                Documento antiguo enviado: ${escapeHtmlDocumentoEmitido(documento)}
            </div>
        `;
    }

    return `
        <div class="small ${item && item.circuito_anterior ? 'text-muted' : 'text-secondary'} mt-1">
            Documento: ${escapeHtmlDocumentoEmitido(documento)}
        </div>
    `;
}

function claseFilaHistorialPresupuesto(item) {
    if (item && item.documento_antiguo_enviado) {
        return 'table-danger';
    }

    if (item && item.circuito_anterior) {
        return 'text-muted historial-presupuesto-circuito-anterior';
    }

    return '';
}

function habilitarAccionOrdenCompraHistorialPresupuesto(response) {
    const idPresupuesto = Number(response && response.id_presupuesto ? response.id_presupuesto : 0) || 0;
    const estadoActual = String(
        (response && (response.estado_comercial_activo || response.estado_actual || '')) || ''
    ).trim().toUpperCase();

    return idPresupuesto > 0 && estadoActual === 'APROBADO';
}

function construirHtmlAccionOrdenCompraHistorialPresupuesto(idPrevisita, idPresupuesto, conSeparador = false) {
    return `
        <span class="d-inline-flex align-items-center ${conSeparador ? 'ml-3' : ''}">
            ${conSeparador ? '<span class="text-muted mr-3">|</span>' : ''}
            <span
                class="v-accion-orden-compra font-weight-bold text-success"
                data-accion="orden_compra_presupuesto"
                data-id="${escapeHtmlDocumentoEmitido(idPrevisita || '')}"
                data-id-presupuesto="${escapeHtmlDocumentoEmitido(idPresupuesto || '')}"
                title="Orden de compra"
                style="cursor:pointer;"
            >
                <i class="fas fa-file-invoice mr-1"></i>OC
            </span>
        </span>
    `;
}

function abrirAcordeonOrdenCompraSeguimiento(idPrevisita) {
    const idSeguimiento = Number(idPrevisita || 0) || 0;
    const hashOrdenCompra = '#collapse4_OC';

    if (!idSeguimiento) {
        if (window.Swal && typeof Swal.fire === 'function') {
            Swal.fire({
                icon: 'error',
                title: 'Orden de compra',
                text: 'No se pudo identificar el seguimiento asociado a la OC.',
                confirmButtonText: 'OK'
            });
        } else {
            window.alert('No se pudo identificar el seguimiento asociado a la OC.');
        }
        return;
    }

    if ($(hashOrdenCompra).length) {
        $('#modalHistorialPresupuesto').modal('hide');
        $('.collapse.show').not(hashOrdenCompra).collapse('hide');
        $(hashOrdenCompra).collapse('show');
        setTimeout(function() {
            const $destino = $(hashOrdenCompra);
            if ($destino.length) {
                $('html, body').animate({ scrollTop: Math.max($destino.offset().top - 90, 0) }, 300);
            }
        }, 250);
        return;
    }

    window.location.href = 'seguimiento_form.php?acci=e&id=' + encodeURIComponent(idSeguimiento) + '&oc=1' + hashOrdenCompra;
}

function construirHtmlHistorialPresupuesto(response) {
    const items = Array.isArray(response && response.items) ? response.items : [];
    const idPrevisita = Number(response && response.id_previsita ? response.id_previsita : 0) || '';
    const idPresupuesto = Number(response && response.id_presupuesto ? response.id_presupuesto : 0) || '';
    const accionesEstadoHtml = construirHtmlAccionesHistorialPresupuesto(
        response && response.acciones_disponibles ? response.acciones_disponibles : [],
        idPrevisita,
        idPresupuesto
    );
    const accionesContactoHtml = construirHtmlAccionesContactoHistorialPresupuesto(
        response && response.acciones_contacto_disponibles ? response.acciones_contacto_disponibles : [],
        idPrevisita,
        idPresupuesto
    );
    const accionOrdenCompraHtml = habilitarAccionOrdenCompraHistorialPresupuesto(response)
        ? construirHtmlAccionOrdenCompraHistorialPresupuesto(idPrevisita, idPresupuesto, Boolean(accionesContactoHtml))
        : '';
    const bloqueAccionesHtml = (accionesEstadoHtml || accionesContactoHtml || accionOrdenCompraHtml) ? `
        <div class="mb-3 pb-2 border-bottom">
            ${accionesEstadoHtml ? `
                <div class="d-flex flex-wrap justify-content-center align-items-center text-center">
                    ${accionesEstadoHtml}
                </div>
            ` : ''}
            ${(accionesContactoHtml || accionOrdenCompraHtml) ? `
                <div class="${accionesEstadoHtml ? 'mt-2' : ''}">
                    <div class="d-flex flex-wrap justify-content-center align-items-center text-center">
                        ${accionesContactoHtml}${accionOrdenCompraHtml}
                    </div>
                </div>
            ` : ''}
        </div>
    ` : '';

    const historialHtml = items.length ? `
        <div class="table-responsive">
            <table class="table table-sm table-bordered table-hover mb-0">
                <thead class="thead-light">
                    <tr>
                        <th>Fecha</th>
                        <th>Usuario</th>
                        <th>Accion</th>
                        <th>Comentarios</th>
                    </tr>
                </thead>
                <tbody>
                    ${items.map((item) => `
                        <tr class="${claseFilaHistorialPresupuesto(item)}">
                            <td>${escapeHtmlDocumentoEmitido(item.fecha_texto || '-')}</td>
                            <td>${escapeHtmlDocumentoEmitido(item.usuario_nombre || '-')}</td>
                            <td>${escapeHtmlDocumentoEmitido(item.accion_label || item.accion || '-')}</td>
                            <td>
                                ${construirHtmlComentariosHistorialPresupuesto(item.comentarios || '')}
                                ${construirHtmlDocumentoHistorialPresupuesto(item)}
                            </td>
                        </tr>
                    `).join('')}
                </tbody>
            </table>
        </div>
    ` : `
        <div class="alert alert-light border mb-0">
            <div class="font-weight-bold mb-1">Sin eventos comerciales</div>
            <div class="text-muted">El historial comercial empieza desde el envio por mail del presupuesto.</div>
        </div>
    `;

    return `
        ${bloqueAccionesHtml}
        ${historialHtml}
    `;
}

function resolverEstadoPresupuestoVisual(estado) {
    let normalizado = String(estado || '').trim().toUpperCase();
    if (normalizado === 'IMPRESO') {
        normalizado = 'EMITIDO';
    }

    let clase = 'text-secondary';
    let badgeClass = 'badge-secondary';
    let label = estado || '';

    if (normalizado === 'EMITIDO') {
        clase = 'text-info';
        badgeClass = 'badge-info';
        label = 'Emitido';
    } else if (normalizado === 'ENVIADO') {
        clase = 'text-primary';
        badgeClass = 'badge-primary';
        label = 'Enviado';
    } else if (normalizado === 'RECIBIDO') {
        clase = 'text-success';
        badgeClass = 'badge-success';
        label = 'Recibido';
    } else if (normalizado === 'RESOLICITADO') {
        clase = 'text-warning';
        badgeClass = 'badge-warning';
        label = 'Resolicitado';
    } else if (normalizado === 'APROBADO') {
        clase = 'text-success';
        badgeClass = 'badge-success';
        label = 'Aprobado';
    } else if (normalizado === 'RECHAZADO') {
        clase = 'text-danger';
        badgeClass = 'badge-danger';
        label = 'Rechazado';
    } else if (normalizado === 'CANCELADO') {
        clase = 'text-dark';
        badgeClass = 'badge-dark';
        label = 'Cancelado';
    } else if (normalizado === 'PENDIENTE') {
        clase = 'text-danger';
        badgeClass = 'badge-danger';
        label = 'Pendiente';
    } else if (normalizado === 'BORRADOR') {
        clase = 'text-secondary';
        badgeClass = 'badge-secondary';
        label = 'Borrador';
    }

    return { clase, badgeClass, label, normalizado };
}

function renderizarBadgeEstadoListado(label, badgeClass) {
    if (!label) {
        return '';
    }

    const clases = ['badge', 'badge-pill', 'estado-chip'];
    if (badgeClass) {
        clases.push(badgeClass);
    }

    return `<span class="${clases.join(' ')}">${escapeHtmlDocumentoEmitido(label)}</span>`;
}

function estadoBloqueaEdicionComercialPresupuestoListado(estado) {
    const normalizado = String(estado || '').trim().toUpperCase();
    return ['APROBADO', 'RECHAZADO', 'CANCELADO'].includes(normalizado);
}

function estadoVisitaBloqueaEdicionListado(estadoVisita) {
    const normalizado = String(estadoVisita || '').trim().toUpperCase();
    return normalizado === 'CANCELADA';
}

function obtenerIndiceColumnaSeguimientoListado(nombreColumna) {
    const nombreBuscado = String(nombreColumna || '').trim().toLowerCase();
    let indice = -1;

    $('#current_table thead th').each(function (index) {
        const nombreActual = $(this).text().trim().toLowerCase();
        if (nombreActual === nombreBuscado) {
            indice = index;
            return false;
        }
    });

    return indice;
}

function actualizarAccionEditarListado($fila, estado) {
    if (!$fila || !$fila.length) {
        return;
    }

    const $iconoVisual = $fila.find('.fa-eye[data-accion="visual"]').first();
    const $iconoEditar = $fila.find('.fa-edit[data-accion="editar"]').first();
    if (!$iconoVisual.length) {
        return;
    }

    const visual = resolverEstadoPresupuestoVisual(estado);
    const estadoVisita = String($fila.attr('data-estado-visita') || '').trim().toUpperCase();
    const bloqueadoComercial = estadoBloqueaEdicionComercialPresupuestoListado(visual.normalizado);
    const bloqueadoVisita = estadoVisitaBloqueaEdicionListado(estadoVisita);
    const bloqueado = bloqueadoComercial || bloqueadoVisita;
    const mensajeBloqueo = bloqueadoComercial
        ? `La edicion de la visita y del presupuesto esta bloqueada porque el circuito comercial esta en ${visual.label || visual.normalizado}.`
        : (bloqueadoVisita
            ? 'La edicion no esta disponible para pre-visitas canceladas.'
            : 'Visualizar');

    $iconoVisual
        .attr('data-bloqueo-comercial', bloqueadoComercial ? '1' : '0')
        .attr('data-estado-bloqueo', bloqueadoComercial ? (visual.label || '') : '')
        .attr('title', mensajeBloqueo);

    if ($.fn.tooltip) {
        $iconoVisual.tooltip('dispose');
        $iconoVisual.tooltip({
            container: 'body',
            trigger: 'hover',
            boundary: 'window'
        });
    }

    if (bloqueado) {
        if ($iconoEditar.length) {
            if ($.fn.tooltip) {
                $iconoEditar.tooltip('dispose');
            }
            $iconoEditar.remove();
        }
        return;
    }

    if ($iconoEditar.length) {
        $iconoEditar
            .attr('data-bloqueo-comercial', '0')
            .attr('data-estado-bloqueo', '')
            .attr('title', 'Editar')
            .removeClass('text-muted');

        if ($.fn.tooltip) {
            $iconoEditar.tooltip('dispose');
            $iconoEditar.tooltip({
                container: 'body',
                trigger: 'hover',
                boundary: 'window'
            });
        }
        return;
    }

    const $nuevoEditar = $('<i class="v-icon-accion p-1 fas fa-edit" data-accion="editar" data-bloqueo-comercial="0" data-estado-bloqueo="" data-toggle="tooltip" title="Editar"></i>');
    $iconoVisual.after($nuevoEditar);

    if ($.fn.tooltip) {
        $nuevoEditar.tooltip({
            container: 'body',
            trigger: 'hover',
            boundary: 'window'
        });
    }
}

function actualizarEstadoPresupuestoListado(idPrevisita, estado) {
    const $fila = $('#current_table').find(`tbody tr[data-id="${idPrevisita}"]`).first();
    if (!$fila.length) {
        return;
    }

    const indicePresupuesto = obtenerIndiceColumnaSeguimientoListado('Presupuesto');
    const $celda = $fila.find('td').eq(indicePresupuesto >= 0 ? indicePresupuesto : 8);
    const visual = resolverEstadoPresupuestoVisual(estado);

    if (!$celda.length) {
        return;
    }

    $fila.attr('data-estado-presupuesto', visual.normalizado || '');
    $celda.html(renderizarBadgeEstadoListado(visual.label, visual.badgeClass));
    actualizarAccionEditarListado($fila, visual.normalizado);

    if ($.fn.dataTable && $.fn.dataTable.isDataTable('#current_table')) {
        const tabla = $('#current_table').DataTable();
        tabla.row($fila).invalidate('dom');
        tabla.draw(false);
    }
}

function recargarListadoSeguimientoDespuesDeCambioComercial() {
    if (typeof recargarTablaSeguimientoPorTiempo === 'function') {
        recargarTablaSeguimientoPorTiempo();
    }
}

function obtenerFilaListadoPresupuesto(idPrevisita) {
    return $('#current_table').find(`tbody tr[data-id="${idPrevisita}"]`).first();
}

function asegurarIconoHistorialPresupuestoListado(idPrevisita) {
    const $fila = obtenerFilaListadoPresupuesto(idPrevisita);
    if (!$fila.length) {
        return;
    }

    const $celdaAcciones = $fila.find('td').last();
    if (!$celdaAcciones.length || $celdaAcciones.find('[data-accion="historial"]').length) {
        return;
    }

    const $icono = $(
        '<i class="v-icon-accion p-1 fas fa-history" data-accion="historial" data-toggle="tooltip" title="Historial de presupuesto"></i>'
    );
    const $iconoDelete = $celdaAcciones.find('[data-accion="delete"]').first();

    if ($iconoDelete.length) {
        $iconoDelete.before($icono);
    } else {
        $celdaAcciones.append($icono);
    }

    if ($.fn.tooltip) {
        $icono.tooltip({
            container: 'body',
            trigger: 'hover',
            boundary: 'window'
        });
    }
}

function abrirModalHistorialPresupuestoDesdeListado(idPrevisita) {
    const $fila = obtenerFilaListadoPresupuesto(idPrevisita);
    if (!$fila.length) {
        return;
    }

    const razonSocial = $fila.find('td').eq(3).text().trim();
    const contextoBase = 'ID: ' + idPrevisita + ' | ' + razonSocial;

    $('#modalHistorialContexto')
        .data('base-context', contextoBase)
        .html(contextoBase);

    $('#modalHistorialPresupuesto').data('id', idPrevisita);
    $('#modalHistorialPresupuestoBody').html(
        '<div class="text-muted">Cargando historial...</div>'
    );
    $('#modalHistorialPresupuesto').modal('show');
    cargarHistorialPresupuesto(idPrevisita);
}

function cerrarModalesYAbrirHistorialPresupuesto(idPrevisita, onComplete) {
    const abrirHistorial = () => {
        abrirModalHistorialPresupuestoDesdeListado(idPrevisita);
        if (typeof onComplete === 'function') {
            window.setTimeout(onComplete, 150);
        }
    };

    const $modalEnvio = $('#modalEnviarDocumentoEmitidoPresupuesto');
    const $modalDocumentos = $('#modalDocumentosEmitidosPresupuesto');

    const cerrarDocumentos = () => {
        if ($modalDocumentos.hasClass('show')) {
            $modalDocumentos
                .off('hidden.bs.modal.postEnvioHistorial')
                .one('hidden.bs.modal.postEnvioHistorial', abrirHistorial)
                .modal('hide');
            return;
        }

        abrirHistorial();
    };

    if ($modalEnvio.hasClass('show')) {
        $modalEnvio
            .off('hidden.bs.modal.postEnvioHistorial')
            .one('hidden.bs.modal.postEnvioHistorial', cerrarDocumentos)
            .modal('hide');
        return;
    }

    cerrarDocumentos();
}

function cerrarModalEnviarYRefrescarDocumentos(idPrevisita, onComplete) {
    const $modalEnviar = $('#modalEnviarDocumentoEmitidoPresupuesto');

    $modalEnviar.one('hidden.bs.modal', function () {
        if (idPrevisita > 0 && $('#modalDocumentosEmitidosPresupuesto').hasClass('show')) {
            cargarDocumentosEmitidosPresupuesto(idPrevisita);
        }

        if (typeof onComplete === 'function') {
            onComplete();
        }
    });

    $modalEnviar.modal('hide');
}

function actualizarEstadoActualModalHistorial(estado) {
    const visual = resolverEstadoPresupuestoVisual(estado);
    const $contexto = $('#modalHistorialContexto');
    const baseContexto = String($contexto.data('base-context') || '').trim();
    let html = escapeHtmlDocumentoEmitido(baseContexto);

    if (visual.label) {
        html += ` | <span class="${escapeHtmlDocumentoEmitido(visual.clase)}">${escapeHtmlDocumentoEmitido(visual.label)}</span>`;
    }

    $contexto.html(html);
}

function cargarHistorialPresupuesto(idPrevisita) {
    $.ajax({
        url: '../03-controller/presupuestos_guardar.php',
        type: 'POST',
        dataType: 'json',
        data: {
            via: 'ajax',
            funcion: 'obtenerHistorialComercialPresupuesto',
            id_previsita: idPrevisita
        },
        success: function (response) {
            if (!response || response.ok !== true) {
                const mensaje = response && response.msg
                    ? response.msg
                    : 'No se pudo cargar el historial.';
                $('#modalHistorialPresupuestoBody').html(
                    `<div class="alert alert-danger mb-0">${escapeHtmlDocumentoEmitido(mensaje)}</div>`
                );
                actualizarEstadoActualModalHistorial('');
                return;
            }

            $('#modalHistorialPresupuesto')
                .data('id', idPrevisita)
                .data('id-presupuesto', response.id_presupuesto || '');

            actualizarEstadoActualModalHistorial(response.estado_actual || '');

            $('#modalHistorialPresupuestoBody').html(
                construirHtmlHistorialPresupuesto(response)
            );
        },
        error: function () {
            $('#modalHistorialPresupuestoBody').html(
                '<div class="alert alert-danger mb-0">Ocurrio un error al consultar el historial.</div>'
            );
            actualizarEstadoActualModalHistorial('');
        }
    });
}

function liberarFocusTrapModalBootstrapTemporalmente($modal) {
    const $modalActivo = $modal && $modal.length ? $modal : $('#modalHistorialPresupuesto');

    if (!$modalActivo.length || !$modalActivo.hasClass('show')) {
        return null;
    }

    const instanciaModal = $modalActivo.data('bs.modal');

    $(document).off('focusin.bs.modal');

    return () => {
        if (!$modalActivo.hasClass('show')) {
            return;
        }

        const instanciaActual = $modalActivo.data('bs.modal') || instanciaModal;

        if (instanciaActual && typeof instanciaActual._enforceFocus === 'function') {
            instanciaActual._enforceFocus();
            return;
        }

        if (instanciaActual && typeof instanciaActual.enforceFocus === 'function') {
            instanciaActual.enforceFocus();
            return;
        }

        $modalActivo.trigger('focus');
    };
}

function solicitarComentariosAccionHistorialPresupuesto(titulo, texto, onConfirm) {
    const ejecutar = (comentarios) => {
        if (typeof onConfirm === 'function') {
            onConfirm(String(comentarios || '').trim());
        }
    };

    if (!window.Swal || typeof Swal.fire !== 'function') {
        const respuesta = window.prompt(`${texto}\n\nComentario (opcional):`, '');
        if (respuesta === null) {
            return;
        }

        ejecutar(respuesta);
        return;
    }

    const restaurarFocusModal = liberarFocusTrapModalBootstrapTemporalmente($('#modalHistorialPresupuesto'));

    Swal.fire({
        icon: 'question',
        title: titulo,
        text: texto,
        input: 'textarea',
        inputLabel: 'Comentarios',
        inputPlaceholder: 'Agregar comentario sobre esta acción (opcional)',
        inputAttributes: {
            maxlength: '2000',
            autocapitalize: 'off'
        },
        showCancelButton: true,
        confirmButtonText: 'Guardar',
        cancelButtonText: 'Cancelar',
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => {
            const input = Swal.getInput();

            if (!input) {
                return;
            }

            input.readOnly = false;
            input.disabled = false;

            window.setTimeout(() => {
                input.focus();

                if (typeof input.setSelectionRange === 'function') {
                    const largo = input.value ? input.value.length : 0;
                    input.setSelectionRange(largo, largo);
                }
            }, 50);
        },
        willClose: () => {
            if (typeof restaurarFocusModal === 'function') {
                restaurarFocusModal();
            }
        }
    }).then((result) => {
        if (!result.isConfirmed) {
            return;
        }

        ejecutar(result.value || '');
    });
}

function abrirModalEnvioDocumentoEmitido(idDocumentoEmitido) {
    resetearModalEnviarDocumentoEmitido();
    $('#modalEnviarDocumentoEmitidoPresupuesto').modal('show');
    renderAlertasModalEnviarDocumento('Cargando configuración de envío...', 'info');

    $.ajax({
        url: '../03-controller/presupuestos_guardar.php',
        type: 'POST',
        dataType: 'json',
        data: {
            via: 'ajax',
            funcion: 'obtenerContextoEnvioDocumentoEmitidoPresupuesto',
            id_documento_emitido: idDocumentoEmitido
        },
        success: function (response) {
            if (!response || response.ok !== true) {
                renderAlertasModalEnviarDocumento(
                    escapeHtmlDocumentoEmitido(response?.msg || 'No se pudo cargar el contexto de envío.'),
                    'danger'
                );
                $('#btnEnviarDocumentoEmitido').prop('disabled', true);
                return;
            }

            const documento = response.documento || {};
            const config = response.config || {};
            const sugerencias = Array.isArray(response.sugerencias_para) ? response.sugerencias_para : [];
            const copias = Array.isArray(response.copias) ? response.copias : [];
            const smtpErrores = Array.isArray(config.smtp_errores) ? config.smtp_errores : [];
            const smtpAdvertencias = Array.isArray(config.smtp_advertencias) ? config.smtp_advertencias : [];

            $('#mail_id_documento_emitido').val(documento.id_documento_emitido || '');
            $('#mail_id_presupuesto').val(documento.id_presupuesto || '');
            $('#mail_id_previsita').val(documento.id_previsita || '');
            $('#mail_documento_para').val(response.para_default || '');
            $('#mail_documento_asunto').val(response.asunto_default || '');
            $('#mail_documento_cuerpo').val(
                normalizarCuerpoMailDocumentoEmitido(response.cuerpo_default || '')
            );
            $('#modalEnviarDocumentoEmitidoContexto').html(
                escapeHtmlDocumentoEmitido(documento.numero_documento || documento.nombre_archivo || 'Documento emitido')
                + (documento.razon_social ? ` | ${escapeHtmlDocumentoEmitido(documento.razon_social)}` : '')
            );

            const opciones = ['<option value="">Seleccionar sugerencia</option>'].concat(
                sugerencias.map((item) => `<option value="${escapeHtmlDocumentoEmitido(item.email || '')}">${escapeHtmlDocumentoEmitido(item.label || item.email || '')} | ${escapeHtmlDocumentoEmitido(item.email || '')}</option>`)
            );
            $('#mail_documento_sugerencias').html(opciones.join(''));
            $('#mail_documento_copias').html(construirHtmlCopiasMailDocumentoEmitido(copias));
            $('#mail_documento_modo').html(
                `Modo actual: <strong>${escapeHtmlDocumentoEmitido(config.modo_envio_label || config.modo_envio || 'Simulación')}</strong>`
            );

            if (String(config.modo_envio || '').toLowerCase() === 'simulacion') {
                renderAlertasModalEnviarDocumento('Modo simulación activo: el correo no se enviará realmente y el presupuesto permanecerá en Emitido.', 'warning');
            } else if (config.smtp_disponible !== true) {
                renderAlertasModalEnviarDocumento(
                    escapeHtmlDocumentoEmitido(config.smtp_transporte_msg || 'El transporte SMTP real no está disponible en este ambiente.'),
                    'danger'
                );
                $('#btnEnviarDocumentoEmitido').prop('disabled', true);
            } else if (smtpErrores.length) {
                renderAlertasModalEnviarDocumento(
                    `La configuración SMTP activa está incompleta.${construirListaAlertasMailDocumento(smtpErrores)}`,
                    'danger'
                );
                $('#btnEnviarDocumentoEmitido').prop('disabled', true);
            } else if (smtpAdvertencias.length) {
                renderAlertasModalEnviarDocumento(
                    `SMTP real activo.${construirListaAlertasMailDocumento(smtpAdvertencias)}`,
                    'warning'
                );
            } else {
                renderAlertasModalEnviarDocumento('<div class="text-center"><strong>Envío real activado:</strong> al presionar “Enviar documento”, el destinatario recibirá este mail.</div>', 'success');
            }
        },
        error: function () {
            renderAlertasModalEnviarDocumento('Ocurrió un error al cargar el contexto de envío.', 'danger');
            $('#btnEnviarDocumentoEmitido').prop('disabled', true);
        }
    });
}

function presupuestoAcciones(elemento){
      elemento = $(elemento);
      const accionable = elemento.is('[data-accion]')
            ? elemento
            : elemento.closest('[data-accion]');

      if (accionable.length) {
            elemento = accionable;
      }

      switch($(elemento).data('accion')) {

            case 'visual': // ver el presupuesto por pantalla
                var id = $(elemento).closest('tr').data('id');
                window.location.href='seguimiento_form.php?acci=v&id='+id;
            break;

            case 'editar': // editar el presupuesto
                if (estadoVisitaBloqueaEdicionListado($(elemento).closest('tr').data('estado-visita'))) {
                    const mensajeBloqueoVisita = 'La edicion no esta disponible para pre-visitas canceladas.';

                    if (window.Swal && typeof Swal.fire === 'function') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Edicion bloqueada',
                            text: mensajeBloqueoVisita,
                            confirmButtonText: 'OK'
                        });
                    } else if (typeof mostrarAdvertencia === 'function') {
                        mostrarAdvertencia(mensajeBloqueoVisita, 4);
                    } else {
                        window.alert(mensajeBloqueoVisita);
                    }
                    break;
                }

                if (String($(elemento).data('bloqueo-comercial') || '0') === '1') {
                    const estadoBloqueo = String($(elemento).data('estado-bloqueo') || '').trim();
                    const mensajeBloqueo = estadoBloqueo
                        ? `La edicion esta bloqueada porque el circuito comercial esta en ${estadoBloqueo}.`
                        : 'La edicion esta bloqueada por el estado comercial actual.';

                    if (window.Swal && typeof Swal.fire === 'function') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Edicion bloqueada',
                            text: mensajeBloqueo,
                            confirmButtonText: 'OK'
                        });
                    } else if (typeof mostrarAdvertencia === 'function') {
                        mostrarAdvertencia(mensajeBloqueo, 4);
                    } else {
                        window.alert(mensajeBloqueo);
                    }
                    break;
                }

                var id = $(elemento).closest('tr').data('id');
                window.location.href='seguimiento_form.php?acci=e&id='+id;
            break;

            case 'documentos_emitidos':
                var fila = $(elemento).closest('tr');
                var idPrevisita = Number(fila.data('id')) || 0;
                var razonSocial = fila.find('td').eq(3).text().trim();

                $('#modalDocumentosEmitidosContexto').html(
                    'ID: ' + idPrevisita + ' | ' + escapeHtmlDocumentoEmitido(razonSocial)
                );

                $('#modalDocumentosEmitidosPresupuesto')
                    .data('id', idPrevisita)
                    .modal('show');

                $('#modalDocumentosEmitidosPresupuestoBody').html(
                    '<div class="text-muted">Cargando documentos...</div>'
                );

                cargarDocumentosEmitidosPresupuesto(idPrevisita);
            break;

            case 'ver_documento_emitido':
                var urlDocumento = $(elemento).data('url') || '';

                if (!urlDocumento) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Documento no disponible',
                        text: 'No se encontró la ruta del documento seleccionado.',
                        confirmButtonText: 'OK'
                    });
                    break;
                }

                window.open(urlDocumento, '_blank', 'noopener');
            break;

            case 'descargar_documento_emitido':
                var urlDescarga = $(elemento).data('url') || '';
                var nombreDescarga = $(elemento).data('nombre') || 'documento.pdf';

                if (!urlDescarga) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Documento no disponible',
                        text: 'No se encontró la ruta del documento seleccionado.',
                        confirmButtonText: 'OK'
                    });
                    break;
                }

                descargarArchivoDocumentoEmitido(urlDescarga, nombreDescarga);
            break;

            case 'mail_documento_emitido':
                var idDocumentoEmitido = Number($(elemento).data('id-documento')) || 0;

                if (idDocumentoEmitido) {
                    abrirModalEnvioDocumentoEmitido(idDocumentoEmitido);
                    break;
                }

                var urlMail = $(elemento).data('url') || '';

                if (!urlMail) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Documento no disponible',
                        text: 'No se encontró la ruta del documento seleccionado.',
                        confirmButtonText: 'OK'
                    });
                    break;
                }

                Swal.fire({
                    icon: 'info',
                    title: 'Próxima etapa',
                    text: 'El envío por mail del documento emitido se va a implementar en la próxima etapa.',
                    confirmButtonText: 'OK'
                });
            break;

            case 'estado_comercial_presupuesto':
                var idPrevisitaEstado = Number($(elemento).data('id') || $('#modalHistorialPresupuesto').data('id') || 0);
                var idPresupuestoEstado = Number($(elemento).data('id-presupuesto') || $('#modalHistorialPresupuesto').data('id-presupuesto') || 0);
                var accionComercial = String($(elemento).data('estado-comercial') || '').trim();
                var confirmTitle = String($(elemento).data('confirm-title') || 'Actualizar estado comercial');
                var confirmText = String($(elemento).data('confirm-text') || 'Se va a registrar un nuevo evento comercial para este presupuesto.');

                if (!idPrevisitaEstado || !accionComercial) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Accion no disponible',
                        text: 'No se pudo identificar el presupuesto que queres actualizar.',
                        confirmButtonText: 'OK'
                    });
                    break;
                }

                const ejecutarActualizacionEstadoComercial = (comentarios) => {
                    Swal.fire({
                        title: 'Actualizando historial...',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    $.ajax({
                        url: '../03-controller/presupuestos_guardar.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            via: 'ajax',
                            funcion: 'registrarEstadoComercialPresupuesto',
                            id_previsita: idPrevisitaEstado,
                            id_presupuesto: idPresupuestoEstado,
                            accion_comercial: accionComercial,
                            comentarios: comentarios || '',
                            id_usuario: window.ACTIVE_USER_ID || 0
                        },
                        success: function (response) {
                            if (!response || response.ok !== true) {
                                const mensajeErrorHistorial = response && response.msg
                                    ? response.msg
                                    : 'Ocurrio un error al actualizar el estado comercial.';

                                if (typeof mostrarMensajeConfirmable === 'function') {
                                    mostrarMensajeConfirmable(
                                        mensajeErrorHistorial,
                                        'ER',
                                        'NO SE PUDO ACTUALIZAR EL HISTORIAL',
                                        'OK'
                                    );
                                } else {
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'No se pudo actualizar el historial',
                                        text: mensajeErrorHistorial,
                                        confirmButtonText: 'OK'
                                    });
                                }
                                return;
                            }

                            actualizarEstadoPresupuestoListado(idPrevisitaEstado, response.estado_actual || '');
                            recargarListadoSeguimientoDespuesDeCambioComercial();
                            cargarHistorialPresupuesto(idPrevisitaEstado);

                            if (typeof mostrarMensajeConfirmable === 'function') {
                                mostrarMensajeConfirmable(
                                    response.msg || 'El estado comercial del presupuesto se actualizo correctamente.',
                                    'EX',
                                    'HISTORIAL ACTUALIZADO',
                                    'OK'
                                );
                            } else {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Historial actualizado',
                                    text: response.msg || 'El estado comercial del presupuesto se actualizo correctamente.',
                                    confirmButtonText: 'OK'
                                });
                            }
                        },
                        error: function () {
                            if (typeof mostrarMensajeConfirmable === 'function') {
                                mostrarMensajeConfirmable(
                                    'Ocurrio un error al registrar el nuevo estado comercial.',
                                    'ER',
                                    'NO SE PUDO ACTUALIZAR EL HISTORIAL',
                                    'OK'
                                );
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'No se pudo actualizar el historial',
                                    text: 'Ocurrio un error al registrar el nuevo estado comercial.',
                                    confirmButtonText: 'OK'
                                });
                            }
                        }
                    });
                };

                solicitarComentariosAccionHistorialPresupuesto(
                    confirmTitle,
                    confirmText,
                    ejecutarActualizacionEstadoComercial
                );
            break;

            case 'contacto_comercial_presupuesto':
                var idPrevisitaContacto = Number($(elemento).data('id') || $('#modalHistorialPresupuesto').data('id') || 0);
                var idPresupuestoContacto = Number($(elemento).data('id-presupuesto') || $('#modalHistorialPresupuesto').data('id-presupuesto') || 0);
                var accionContacto = String($(elemento).data('estado-comercial') || '').trim();
                var confirmTitleContacto = String($(elemento).data('confirm-title') || 'Registrar contacto comercial');
                var confirmTextContacto = String($(elemento).data('confirm-text') || 'Se va a registrar un nuevo contacto comercial para este presupuesto.');

                if (!idPrevisitaContacto || !accionContacto) {
                    if (typeof mostrarMensajeConfirmable === 'function') {
                        mostrarMensajeConfirmable(
                            'No se pudo identificar el presupuesto sobre el que queres registrar el contacto.',
                            'ER',
                            'ACCION NO DISPONIBLE',
                            'OK'
                        );
                    } else if (window.Swal && typeof Swal.fire === 'function') {
                        Swal.fire({
                            icon: 'error',
                            title: 'Accion no disponible',
                            text: 'No se pudo identificar el presupuesto sobre el que queres registrar el contacto.',
                            confirmButtonText: 'OK'
                        });
                    }
                    break;
                }

                const ejecutarRegistroContactoComercial = (comentarios) => {
                    Swal.fire({
                        title: 'Registrando contacto...',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    $.ajax({
                        url: '../03-controller/presupuestos_guardar.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            via: 'ajax',
                            funcion: 'registrarContactoComercialPresupuesto',
                            id_previsita: idPrevisitaContacto,
                            id_presupuesto: idPresupuestoContacto,
                            accion_comercial: accionContacto,
                            comentarios: comentarios || '',
                            id_usuario: window.ACTIVE_USER_ID || 0
                        },
                        success: function (response) {
                            if (!response || response.ok !== true) {
                                const mensajeErrorContacto = response && response.msg
                                    ? response.msg
                                    : 'Ocurrio un error al registrar el contacto comercial.';

                                if (typeof mostrarMensajeConfirmable === 'function') {
                                    mostrarMensajeConfirmable(
                                        mensajeErrorContacto,
                                        'ER',
                                        'NO SE PUDO REGISTRAR EL CONTACTO',
                                        'OK'
                                    );
                                } else if (window.Swal && typeof Swal.fire === 'function') {
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'No se pudo registrar el contacto',
                                        text: mensajeErrorContacto,
                                        confirmButtonText: 'OK'
                                    });
                                }
                                return;
                            }

                            actualizarEstadoPresupuestoListado(idPrevisitaContacto, response.estado_actual || '');
                            cargarHistorialPresupuesto(idPrevisitaContacto);

                            if (typeof mostrarMensajeConfirmable === 'function') {
                                mostrarMensajeConfirmable(
                                    response.msg || 'El contacto comercial se registro correctamente.',
                                    'EX',
                                    'CONTACTO REGISTRADO',
                                    'OK'
                                );
                            } else if (window.Swal && typeof Swal.fire === 'function') {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Contacto registrado',
                                    text: response.msg || 'El contacto comercial se registro correctamente.',
                                    confirmButtonText: 'OK'
                                });
                            }
                        },
                        error: function () {
                            if (typeof mostrarMensajeConfirmable === 'function') {
                                mostrarMensajeConfirmable(
                                    'Ocurrio un error al registrar el contacto comercial.',
                                    'ER',
                                    'NO SE PUDO REGISTRAR EL CONTACTO',
                                    'OK'
                                );
                            } else if (window.Swal && typeof Swal.fire === 'function') {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'No se pudo registrar el contacto',
                                    text: 'Ocurrio un error al registrar el contacto comercial.',
                                    confirmButtonText: 'OK'
                                });
                            }
                        }
                    });
                };

                solicitarComentariosAccionHistorialPresupuesto(
                    confirmTitleContacto,
                    confirmTextContacto,
                    ejecutarRegistroContactoComercial
                );
            break;

            case 'reabrir_comercial_presupuesto':
                var idPrevisitaReapertura = Number($(elemento).data('id') || $('#modalHistorialPresupuesto').data('id') || 0);
                var idPresupuestoReapertura = Number($(elemento).data('id-presupuesto') || $('#modalHistorialPresupuesto').data('id-presupuesto') || 0);
                var confirmTitleReapertura = String($(elemento).data('confirm-title') || 'Reabrir presupuesto');
                var confirmTextReapertura = String($(elemento).data('confirm-text') || 'Se va a reabrir el circuito comercial del presupuesto.');

                if (!idPrevisitaReapertura) {
                    if (window.Swal && typeof Swal.fire === 'function') {
                        Swal.fire({
                            icon: 'error',
                            title: 'Accion no disponible',
                            text: 'No se pudo identificar el presupuesto que queres reabrir.',
                            confirmButtonText: 'OK'
                        });
                    }
                    break;
                }

                const ejecutarReaperturaComercial = (comentarios) => {
                    Swal.fire({
                        title: 'Reabriendo circuito...',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    $.ajax({
                        url: '../03-controller/presupuestos_guardar.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            via: 'ajax',
                            funcion: 'registrarReaperturaComercialPresupuesto',
                            id_previsita: idPrevisitaReapertura,
                            id_presupuesto: idPresupuestoReapertura,
                            comentarios: comentarios || '',
                            id_usuario: window.ACTIVE_USER_ID || 0
                        },
                        success: function (response) {
                            if (!response || response.ok !== true) {
                                const mensajeErrorReapertura = response && response.msg
                                    ? response.msg
                                    : 'Ocurrio un error al reabrir el circuito comercial.';

                                Swal.fire({
                                    icon: 'error',
                                    title: 'No se pudo reabrir el circuito',
                                    text: mensajeErrorReapertura,
                                    confirmButtonText: 'OK'
                                });
                                return;
                            }

                            actualizarEstadoPresupuestoListado(idPrevisitaReapertura, response.estado_actual || '');
                            cargarHistorialPresupuesto(idPrevisitaReapertura);

                            Swal.fire({
                                icon: 'success',
                                title: 'Circuito reabierto',
                                text: response.msg || 'El circuito comercial se reabrio correctamente.',
                                confirmButtonText: 'OK'
                            });
                        },
                        error: function () {
                            Swal.fire({
                                icon: 'error',
                                title: 'No se pudo reabrir el circuito',
                                text: 'Ocurrio un error al reabrir el circuito comercial.',
                                confirmButtonText: 'OK'
                            });
                        }
                    });
                };

                solicitarComentariosAccionHistorialPresupuesto(
                    confirmTitleReapertura,
                    confirmTextReapertura,
                    ejecutarReaperturaComercial
                );
            break;

            case 'orden_compra_presupuesto':
                var idPrevisitaOrdenCompraPresupuesto = Number(
                    $(elemento).data('id') || $('#modalHistorialPresupuesto').data('id') || 0
                );
                abrirAcordeonOrdenCompraSeguimiento(idPrevisitaOrdenCompraPresupuesto);
            break;

            case 'orden_compra_seguimiento':
                var idOrdenCompraSeguimiento = $(elemento).closest('tr').data('id');
                window.location.href='seguimiento_form.php?acci=e&id='+idOrdenCompraSeguimiento+'&oc=1#collapse4_OC';
            break;

            case 'dashboard_seguimiento':
                var idPrevisitaDashboard = Number($(elemento).data('id') || $(elemento).closest('tr').data('id') || 0);
                abrirModalDashboardSeguimientoDesdeListado(idPrevisitaDashboard);
            break;

            case 'asignar_agentes':
                var idPrevisitaAgentes = Number($(elemento).data('id') || $(elemento).closest('tr').data('id') || 0);
                abrirModalAsignarAgentesSeguimientoDesdeListado(idPrevisitaAgentes);
            break;

            case 'quitar_agente_seguimiento':
                quitarAgenteSeguimiento(Number($(elemento).data('idUsuario')) || 0, String($(elemento).data('nombre') || ''));
            break;

            case 'asignar_obra':
                var idPrevisitaObra = Number($(elemento).data('id') || $(elemento).closest('tr').data('id') || 0);
                abrirModalAsignarObraSeguimientoDesdeListado(idPrevisitaObra);
            break;

            case 'quitar_obra_seguimiento':
                quitarObraSeguimiento(Number($(elemento).data('idObra')) || 0, String($(elemento).data('nombre') || ''));
            break;

            case 'pdf': // generar pdf del usuario
                var id = $(elemento).closest('tr').data('id');

                    $.ajax({
                        url: '../04-modelo/presupuestosModel.php',
                        type: 'POST',
                        dataType: 'json',
                        //data: $('#inversion').serialize(), [example]
                        data: {
                        'id'      : id,
                        'via'     : 'ajax',   
                        'funcion' : 'modGetClientesById',      
                        },
                        success: function (data) {
                        //console.log('success: '+(data));
                            agentePdf = Object.values(data);                               

                    var dd = {
                        content: [
                            {
                                style: 'tableExample',
                                table: {
                                    widths: ['85%', '15%'],
                                    headerRows: 2,
                                    body: [
                                        [{border: [true, true, false, false], text: 'Razón Social'}, {border: [false, true, true, false], text: 'Nro. cliente', alignment: 'center'}],
                                        [{border: [true, false, false, true], text: agentePdf['0']['razon_social'], style: 'header'}, {border: [false, false, true, true], text: agentePdf['0']['id_cliente'], style: 'header', alignment: 'center'}],
                                    ]
                                }
                            },

                            {
                                style: 'tableExample',
                                table: {
                                    widths: ['35%', '65%'],
                                    headerRows: 1,
                                    body: [
                                        [{text: 'Datos de la empresa', style: 'tableHeader'}, {}],
                                        ['CUIT:', agentePdf['0']['cuit']],
                                        ['Email:', agentePdf['0']['email']],
                                        ['Estado:', agentePdf['0']['estado']],
                                    ]
                                },
                                layout: 'lightHorizontalLines'
                            },
                            {
                                style: 'tableExample',
                                table: {
                                    widths: ['35%', '65%'],
                                    headerRows: 1,
                                    body: [
                                        [{text: 'Domicilio fiscal', style: 'tableHeader'}, {}],
                                        ['Provincia:', agentePdf['0']['provincianom']],
                                        ['Partido:', agentePdf['0']['partidonom']],
                                        ['Localidad:', agentePdf['0']['localidadnom']],
                                        ['Calle:', agentePdf['0']['callenom']],
                                        ['Altura:', agentePdf['0']['dirfis_altura']],
                                        ['Piso:', agentePdf['0']['dirfis_piso']],
                                        ['Depto:', agentePdf['0']['dirfis_depto']],
                                        ['CP:', agentePdf['0']['dirfis_cp']],
                                        ['Teléfono:', agentePdf['0']['telefono']],
                                    ]
                                },
                                layout: 'lightHorizontalLines'
                            },
                            {
                                style: 'tableExample',
                                table: {
                                    widths: ['35%', '65%'],
                                    headerRows: 1,
                                    body: [
                                        [{text: 'Contacto principal', style: 'tableHeader'}, {}],
                                        ['Apellido y Nombre(s):', agentePdf['0']['contacto_pri']],
                                        ['Celular:', agentePdf['0']['contacto_pri_celular']],
                                        ['Email:', agentePdf['0']['contacto_pri_email']],
                                    ]
                                },
                                layout: 'lightHorizontalLines'
                            },
                            {
                                style: 'tableExample',
                                table: {
                                    widths: ['35%', '65%'],
                                    headerRows: 1,
                                    body: [
                                        [{text: 'Contacto pago a proveedores', style: 'tableHeader'}, {}],
                                        ['Apellido y Nombre(s):', agentePdf['0']['contacto_papro']],
                                        ['Celular:', agentePdf['0']['contacto_papro_celular']],
                                        ['Email:', agentePdf['0']['contacto_papro_email']],
                                    ]
                                },
                                layout: 'lightHorizontalLines'
                            },        
                            {
                                style: 'tableExample',
                                table: {
                                    widths: ['50%', '50%'],
                                    headerRows: 1,
                                    body: [
                                        [{text: 'Plataformas', style: 'tableHeader'}, {}],
                                        ['Plataforma de licitaciones:', agentePdf['0']['plat_licitacion']],
                                        ['Plataforma de pagos:', agentePdf['0']['plat_pagos']],
                                        ['Plataforma de documentación:', agentePdf['0']['plat_documentacion']]
                                    ]
                                },
                                layout: 'lightHorizontalLines'
                            }
                        ],
                        styles: {
                            header: {
                                fontSize: 18,
                                bold: true,
                                margin: [0, 0, 0, 10]
                            },
                            subheader: {
                                fontSize: 16,
                                bold: true,
                                margin: [0, 10, 0, 5]
                            },
                            tableExample: {
                                margin: [0, 5, 0, 15]
                            },
                            tableHeader: {
                                bold: true,
                                fontSize: 13,
                                color: 'black'
                            }
                        },
                        defaultStyle: {
                            // alignment: 'justify'
                        }
                                            
                                        }
                                        pdfMake.createPdf(dd).open();
                                    },
                                    error: function (data) {
                                        console.log('error: '+Object.values(data));
                                    }
                                });


            break;

            case 'cancelar':
                    Swal.fire({
                        icon: 'warning',
                        title: 'Los datos ingresados o modificados no seran registrados',
                        text: "¿Deseas cancelar de todas maneras?",
                        showDenyButton: true,
                        confirmButtonText: 'Si',
                        denyButtonText: 'No',
                        allowOutsideClick: false,
                        allowEscapeKey: false
                    }).then((result) => {
                        /* Read more about isConfirmed, isDenied below */
                        if (result.isConfirmed) {
                            window.location.href='seguimiento_de_obra_listado.php';
                        } else if (result.isDenied) {

                        }
                    })  
            break;

            case 'delete':
                    var id = $(elemento).closest('tr').data('id');

                    mostrarConfirmacion(
                        'Estás a punto de eliminar un seguimiento completo, ¿confirmás?',
                        () => {
                            // 1) Primero: borrado lógico en DB
                            simpleUpdateInDB(
                                '../06-funciones_php/funciones.php',
                                'previsitas',
                                { estado_visita: 'Eliminada' },
                                [{ columna: 'id_previsita', condicion: '=', valorCompara: id }]
                            )
                            .then((ok) => {
                                // 2) Si OK: eliminar la fila del datatable y avisar éxito
                                if (ok === true) {
                                    dtableRowDelete("current_table", id);
                                    mostrarExito('Seguimiento eliminado correctamente.');
                                } else {
                                    // Si no vino true (vino false u otra cosa): avisar error
                                    mostrarError('No se pudo eliminar el seguimiento. No se aplicaron cambios.');
                                }
                            })
                            .catch((err) => {
                                // Error AJAX / parse / server
                                console.error(err);
                                mostrarError('Ocurrió un error al intentar eliminar el seguimiento.');
                            });
                        },
                        () => {
                            // Cancelado: no hacer nada
                        },
                        'AD',
                        'Confirmar',
                        'Cancelar'
                    );

            break;    

            break;

            case 'vertodos':
                $('.v-accion-ver-todos i').removeClass("fa-eye").addClass("fa-eye-slash");
                $('.v-accion-ver-todos').removeClass("btn-success").addClass("btn-warning");
                elemento.removeClass("btn-warning").addClass('btn-success').find('i').removeClass("fa-eye-slash").addClass('fa-eye');

                $.ajax({
                    url: '../03-controller/presupuestosController.php',
                    type: 'POST',
                    dataType: 'json',
                    //data: $('#currentForm').serialize()+"&ajax=on&accion=eliminar",
                    data: {
                            'ajax'    : 'on', 
                            'funcion' : 'poblarDatableAll',
                            'tds'     : new Array('id_cliente', 'log_alta','estado', 'razon_social', 'cuit', 'telefono', 'email', 'contacto_pri', 'contacto_pri_celular', 'contacto_pri_email'), 
                            'filtro'  : elemento.data('filtro')
                    },
                    success: function (data) {
                    //console.log('success: '+(data));
                    $('#current_table').DataTable().destroy();
                    $('#current_table tbody').html(data);
                        $(function () {
                            $("#current_table").DataTable({
                            "dom": '<"dt-top-container"<l><"dt-center-in-div"B><f>r>t<ip>',
                            "responsive": true, "lengthChange": true, "autoWidth": false,
                            "buttons": ["copy", "csv", "excel", "pdf", "print", "colvis"],
                            "language": {"url": "//cdn.datatables.net/plug-ins/1.12.1/i18n/es-ES.json"},
                            "columns": [{ "width": "1%" }, { "width": "6%" }, { "width": "5%" }, null, { "width": "8%" }, { "width": "10%" }, { "width": "10%" }, { "width": "10%" }, { "width": "11%" }, { "width": "10%" }, { "width": "6%" }]
                            }).buttons().container().appendTo('#current_table_wrapper .col-md-6:eq(0)');
                        });
                    },
                    error: function (data) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Algó ha salido mal',
                            text: "Intentalo más tarde o comunicate con el administrador",
                            confirmButtonText: 'OK',
                            allowOutsideClick: false,
                            allowEscapeKey: false
                        }).then((result) => {
                            /* Read more about isConfirmed, isDenied below */
                            if (result.isConfirmed) {
                                window.location.href='listado_personal.php';
                            }
                        })
                    }
                });   
            break;

            case 'passOnOff':
                $('.v-ver-pass').toggleClass("fa-eye-slash");            
                $('.v-ver-pass').toggleClass("fa-eye");  
                
                if($('.v-ver-pass').data('estado')!='on'){
                    $('.v-ver-pass').data('estado','on');
                    $("#password").attr('type','text');
                }else{
                    $('.v-ver-pass').data('estado','off');
                    $("#password").attr('type','password');
                }

            break;

            case 'guardar':
                alert("guardar");
            break;
    
            case 'historial':

                var fila = $(elemento).closest('tr');
                var id   = Number(fila.data('id')) || 0;

                // Obtener Razón Social (columna 3 del datatable)
                // Índices reales según tu tabla:
                // 0 ID
                // 1 Ingreso
                // 2 CUIT
                // 3 Razón Social  <-- esta
                abrirModalHistorialPresupuestoDesdeListado(id);

            break;
    }
}

$(document).on('hidden.bs.modal', '#modalDocumentosEmitidosPresupuesto', function(){
    $(this).find('[data-toggle="tooltip"]').tooltip('dispose');
});

$(document).on('hidden.bs.modal', '#modalHistorialPresupuesto', function(){
    $(this).removeData('id').removeData('id-presupuesto');
    $('#modalHistorialContexto').removeData('base-context').html('');
    $('#modalHistorialPresupuestoBody').html('<div class="text-muted">Cargando historial...</div>');
});

$(document).on('hidden.bs.modal', '#modalDashboardSeguimiento', function(){
    resetearModalDashboardSeguimiento();
});

$(document).on('hidden.bs.modal', '#modalEnviarDocumentoEmitidoPresupuesto', function(){
    resetearModalEnviarDocumentoEmitido();
});

$(document).on('change', '#mail_documento_sugerencias', function () {
    const email = String($(this).val() || '').trim();
    if (!email) {
        return;
    }

    const actual = String($('#mail_documento_para').val() || '').trim();
    if (!actual) {
        $('#mail_documento_para').val(email);
        return;
    }

    const lista = actual.split(',').map((item) => item.trim()).filter(Boolean);
    if (!lista.includes(email)) {
        lista.push(email);
    }
    $('#mail_documento_para').val(lista.join(', '));
});

$(document).on('submit', '#formEnviarDocumentoEmitidoPresupuesto', function (e) {
    e.preventDefault();

    const ccEmails = [];
    const ccoEmails = [];

    $('.mail-documento-copia:checked').each(function () {
        const email = String($(this).val() || '').trim();
        const tipo = String($(this).data('tipo') || 'cco').trim().toLowerCase();
        if (!email) {
            return;
        }

        if (tipo === 'cc') {
            ccEmails.push(email);
        } else {
            ccoEmails.push(email);
        }
    });

    const payload = {
        via: 'ajax',
        funcion: 'enviarDocumentoEmitidoPresupuesto',
        id_documento_emitido: $('#mail_id_documento_emitido').val(),
        id_presupuesto: $('#mail_id_presupuesto').val(),
        id_previsita: $('#mail_id_previsita').val(),
        para_email: $('#mail_documento_para').val(),
        asunto: $('#mail_documento_asunto').val(),
        cuerpo: $('#mail_documento_cuerpo').val(),
        'cc_email[]': ccEmails,
        'cco_email[]': ccoEmails,
        cco_manual: $('#mail_documento_cco_manual').val(),
        id_usuario: window.ACTIVE_USER_ID || 0
    };

    const formData = new FormData();
    formData.append('via', payload.via);
    formData.append('funcion', payload.funcion);
    formData.append('id_documento_emitido', payload.id_documento_emitido);
    formData.append('id_presupuesto', payload.id_presupuesto);
    formData.append('id_previsita', payload.id_previsita);
    formData.append('para_email', payload.para_email);
    formData.append('asunto', payload.asunto);
    formData.append('cuerpo', payload.cuerpo);
    formData.append('cco_manual', payload.cco_manual);
    formData.append('id_usuario', payload.id_usuario);
    ccEmails.forEach(function (email) {
        formData.append('cc_email[]', email);
    });
    ccoEmails.forEach(function (email) {
        formData.append('cco_email[]', email);
    });

    try {
        if (window.DocumentoEmitidoAdjuntos && typeof window.DocumentoEmitidoAdjuntos.appendToFormData === 'function') {
            window.DocumentoEmitidoAdjuntos.appendToFormData(formData);
        } else if (window.DocumentoEmitidoAdjuntos && typeof window.DocumentoEmitidoAdjuntos.getFiles === 'function' && window.DocumentoEmitidoAdjuntos.getFiles().length) {
            renderAlertasModalEnviarDocumento('No se pudieron anexar los adjuntos seleccionados. Recarga la pagina e intenta nuevamente.', 'danger');
            return;
        }
    } catch (error) {
        renderAlertasModalEnviarDocumento(escapeHtmlDocumentoEmitido(error.message || 'No se pudieron anexar los adjuntos seleccionados.'), 'danger');
        return;
    }

    $('#btnEnviarDocumentoEmitido').prop('disabled', true);
    renderAlertasModalEnviarDocumento('Procesando envío...', 'info');

    $.ajax({
        url: '../03-controller/presupuestos_guardar.php',
        type: 'POST',
        dataType: 'json',
        data: formData,
        processData: false,
        contentType: false,
        success: function (response) {
            $('#btnEnviarDocumentoEmitido').prop('disabled', false);

            if (!response || response.ok !== true) {
                renderAlertasModalEnviarDocumento(
                    escapeHtmlDocumentoEmitido(response?.msg || 'No se pudo procesar el envío del documento.'),
                    'danger'
                );
                return;
            }

            const idPrevisita = Number(response?.documento?.id_previsita || $('#mail_id_previsita').val() || 0);
            const estadoPresupuesto = String(response?.estado_presupuesto_actual || '').trim();
            const impactaHistorialComercial = response?.impacta_historial_comercial === true;

            if (estadoPresupuesto) {
                actualizarEstadoPresupuestoListado(idPrevisita, estadoPresupuesto);
            }
            if (idPrevisita > 0 && impactaHistorialComercial) {
                asegurarIconoHistorialPresupuestoListado(idPrevisita);
            }

            if ($('#modalHistorialPresupuesto').hasClass('show') && idPrevisita > 0 && impactaHistorialComercial) {
                cargarHistorialPresupuesto(idPrevisita);
            }

            if (impactaHistorialComercial && idPrevisita > 0) {
                cerrarModalesYAbrirHistorialPresupuesto(idPrevisita, function () {
                    mostrarSwalResultadoEnvioDocumento(response);
                });
            } else {
                cerrarModalEnviarYRefrescarDocumentos(idPrevisita, function () {
                    mostrarSwalResultadoEnvioDocumento(response);
                });
            }
            return;

            Swal.fire({
                icon: response.estado_envio === 'simulado' ? 'info' : 'success',
                title: response.estado_envio === 'simulado' ? 'Simulación registrada' : 'Documento enviado',
                text: response.msg || 'Operación realizada correctamente.',
                confirmButtonText: 'OK'
            });
        },
        error: function () {
            $('#btnEnviarDocumentoEmitido').prop('disabled', false);
            renderAlertasModalEnviarDocumento('Ocurrió un error al procesar el envío del documento.', 'danger');
        }
    });
});
