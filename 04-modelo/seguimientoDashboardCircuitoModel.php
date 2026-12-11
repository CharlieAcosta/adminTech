<?php

// Estado, avance de solicitudes y cronologia del Panel. Solo lectura.
require_once __DIR__ . '/previsitaWorkflowModel.php';
require_once __DIR__ . '/presupuestoComercialLockModel.php';
require_once __DIR__ . '/presupuestoIntervencionesModel.php';

function dashboardCircuitoFecha(?string $valor): ?string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: \d{2}:\d{2}:\d{2})?$/D', (string)$valor, $partes)
        || !checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1])) {
        return null;
    }

    return substr($valor, 0, 10);
}

function dashboardCircuitoEtapa(?string $inicio, ?string $fin, string $estado, string $hoy, string $motivo = ''): array
{
    $corte = $fin ?? ($estado === 'En curso' ? $hoy : null);
    if (($inicio !== null && $inicio > $hoy) || ($fin !== null && $fin > $hoy)
        || ($inicio !== null && $corte !== null && $corte < $inicio)) {
        return ['inicio' => null, 'fin' => null, 'dias' => null, 'estado' => 'N/D', 'motivo' => 'Fechas inconsistentes.'];
    }

    $dias = $inicio !== null && $corte !== null
        ? (new DateTimeImmutable($inicio))->diff(new DateTimeImmutable($corte))->days
        : null;

    return compact('inicio', 'fin', 'dias', 'estado', 'motivo');
}

function dashboardCircuitoPresupuesto(?array $presupuesto, array $documento, string $comercial, bool $tieneOcValida, string $hoy): array
{
    $motivo = 'De la generación registrada a la primera emisión.';
    if ($presupuesto === null) {
        return dashboardCircuitoEtapa(null, null, 'Pendiente', $hoy, $motivo);
    }

    $inicio = dashboardCircuitoFecha($presupuesto['created_at'] ?? null);
    if ($inicio !== null && $inicio > $hoy) {
        $inicio = null;
    }
    $fin = dashboardCircuitoFecha($documento['primera_emision'] ?? null);
    if ($fin !== null && $fin <= $hoy && ($inicio === null || $fin >= $inicio)) {
        return dashboardCircuitoEtapa($inicio, $fin, 'Finalizada', $hoy, $motivo);
    }

    $interno = normalizarEstadoPresupuestoIntervencion($presupuesto['estado'] ?? null);
    if (!empty($documento['id_documento_emitido']) || in_array($interno, ['EMITIDO', 'APROBADO'], true)
        || $comercial !== '' || $tieneOcValida) {
        return dashboardCircuitoEtapa($inicio, null, 'Finalizada', $hoy, 'Sin fecha de primera emisión verificable.');
    }
    if ($interno === 'BORRADOR') {
        return dashboardCircuitoEtapa($inicio, null, 'En curso', $hoy, $motivo);
    }

    return dashboardCircuitoEtapa($inicio, null, 'N/D', $hoy, 'Estado del presupuesto sin evidencia suficiente.');
}

function dashboardCircuitoEjecucion(?array $obra, ?string $inicioHistorico, string $hoy): array
{
    if ($obra === null) {
        return dashboardCircuitoEtapa(null, null, 'Pendiente', $hoy, 'Sin obra vinculada.');
    }
    $inicio = dashboardCircuitoFecha($inicioHistorico);
    $finInformado = $obra['fecha_finalizacion'];
    if ($inicio === null || $inicio > $hoy) {
        return dashboardCircuitoEtapa(null, null, 'N/D', $hoy, 'Sin fecha histórica de inicio válida.');
    }
    if ($finInformado !== null && !seguimientoJornalesValidarFechaFinalizacion($finInformado, $inicio, $hoy)['ok']) {
        return dashboardCircuitoEtapa($inicio, null, 'N/D', $hoy, 'Fecha de finalización inválida.');
    }

    $periodo = seguimientoJornalesResolverPeriodo($inicio, $finInformado, $hoy);
    return dashboardCircuitoEtapa($periodo['inicio'], $periodo['fin_informada'] ? $periodo['fin'] : null,
        $periodo['fin_informada'] ? 'Finalizada' : 'En curso', $hoy);
}

function dashboardCircuitoEstado(array $previsita, ?array $presupuesto, string $comercial, array $oc, ?array $obra, array $ejecucion): array
{
    $visita = normalizarEstadoWorkflowPrevisita($previsita['estado_visita']);
    $estadoOc = ['pendiente' => 'OC pendiente', 'cargada' => 'OC cargada', 'observada' => 'OC observada'][$oc['estado']] ?? '';
    $etiquetaComercial = $comercial === '' ? '' : etiquetaEstadoPresupuestoIntervencion($comercial);
    $secundario = '';
    $motivo = '';
    if ($obra !== null) {
        $etiqueta = ['Finalizada' => 'Obra finalizada', 'En curso' => 'En ejecución'][$ejecucion['estado']] ?? 'N/D';
        $motivo = $ejecucion['motivo'];
        if ($etiqueta !== 'N/D' || $obra['fecha_finalizacion'] !== null) {
            $secundario = implode(' · ', array_filter([$etiquetaComercial, $estadoOc]));
            return compact('etiqueta', 'secundario', 'motivo');
        }
    }

    $estadoPresupuesto = [
        'BORRADOR' => 'Presupuesto generado', 'EMITIDO' => 'Presupuesto generado', 'IMPRESO' => 'Presupuesto generado',
        'GENERADO' => 'Presupuesto generado', 'APROBADO' => 'OC pendiente',
        'ENVIADO' => 'Enviado', 'RECIBIDO' => 'Recibido', 'RESOLICITADO' => 'Resolicitado',
        'RECHAZADO' => 'Rechazado', 'CANCELADO' => 'Cancelado',
    ];
    if ($estadoOc === 'OC cargada' || $estadoOc === 'OC observada') {
        $etiqueta = $estadoOc;
        $secundario = $etiquetaComercial;
    } elseif ($visita === 'CANCELADA') {
        $etiqueta = 'Visita cancelada';
    } elseif ($presupuesto !== null) {
        $etiqueta = $estadoOc ?: ($estadoPresupuesto[$comercial ?: strtoupper((string)$presupuesto['estado'])] ?? 'N/D');
    } else {
        $etiqueta = match ($visita) {
            'PROGRAMADA', 'REPROGRAMADA', 'VENCIDA' => 'Visita ' . strtolower(etiquetaEstadoWorkflowPrevisita($visita)),
            'EJECUTADA' => 'Presupuesto pendiente',
            default => trim((string)$previsita['estado_visita']) === '' && dashboardCircuitoFecha($previsita['log_alta']) !== null
                ? 'Solicitud ingresada' : 'N/D',
        };
    }
    if ($etiqueta === 'N/D' && $motivo === '') {
        $motivo = 'Estado sin evidencia suficiente.';
    }

    return compact('etiqueta', 'secundario', 'motivo');
}

function dashboardCircuitoComercial(array $eventos, string $estado, string $hoy): array
{
    $cierres = ['aprobado' => 'Finalizada', 'rechazado' => 'Rechazada', 'cancelado' => 'Cancelada'];
    $inicio = $fin = $ultimoCierre = null;
    foreach ($eventos as $evento) {
        $fecha = dashboardCircuitoFecha($evento['created_at']);
        if ($fecha === null) {
            continue;
        }
        $accion = $evento['accion'];
        if ($accion === 'reabierto') {
            $inicio = $fecha;
            $fin = $ultimoCierre = null;
        } elseif ($accion === 'enviado' && $evento['envio_valido'] && $evento['estado_resultante'] === 'ENVIADO') {
            if ($fin === null) {
                $inicio ??= $fecha;
            }
        } elseif (isset($cierres[$accion]) && $evento['estado_resultante'] === strtoupper($accion)) {
            if ($ultimoCierre !== $accion) {
                $fin = $fecha;
                $ultimoCierre = $accion;
            }
        }
    }

    $cierreVigente = strtolower($estado);
    if (isset($cierres[$cierreVigente])) {
        return dashboardCircuitoEtapa($inicio, $ultimoCierre === $cierreVigente ? $fin : null, $cierres[$cierreVigente], $hoy,
            'Intervalo del ciclo del presupuesto y modo activos.');
    }
    if (in_array($estado, ['ENVIADO', 'RECIBIDO', 'RESOLICITADO'], true)) {
        return dashboardCircuitoEtapa($fin === null ? $inicio : null, null, 'En curso', $hoy, 'Ciclo comercial activo.');
    }

    return dashboardCircuitoEtapa(null, null, 'Pendiente', $hoy);
}

function dashboardCircuitoMateriales(array $lineas, array $pedidos, bool $historialSuficiente, ?bool $habilitado): array
{
    $elegibles = [];
    foreach ($lineas as $linea) {
        if ((int)$linea['incluir_en_total'] !== 0 && (float)$linea['cantidad'] > 0) {
            $clave = (int)$linea['id_material'] . '|' . (int)$linea['tarea_nro'];
            if (isset($elegibles[$clave])) {
                return ['valor' => null, 'estado' => 'N/D', 'motivo' => 'Hay lineas con la misma identidad de material y tarea.'];
            }
            $elegibles[$clave] = (float)$linea['cantidad'];
        }
    }
    if (!$elegibles) {
        return ['valor' => null, 'estado' => 'N/A', 'motivo' => 'Sin materiales presupuestados elegibles.'];
    }
    if (!$historialSuficiente) {
        return ['valor' => null, 'estado' => 'N/D', 'motivo' => 'Historial formal de pedidos incompleto o no disponible.'];
    }
    $cumplimiento = 0.0;
    foreach ($elegibles as $clave => $cantidad) {
        $cumplimiento += min(1.0, max(0.0, (float)($pedidos[$clave]['cantidad_kpi'] ?? 0)) / $cantidad);
    }
    if ($cumplimiento === 0.0 && $habilitado !== true) {
        return $habilitado === false
            ? ['valor' => null, 'estado' => 'N/A', 'motivo' => 'Los pedidos de materiales aún no están habilitados.']
            : ['valor' => null, 'estado' => 'N/D', 'motivo' => 'No se pudo comprobar la habilitación de pedidos.'];
    }

    return ['valor' => round($cumplimiento / count($elegibles) * 100, 1), 'estado' => 'disponible', 'motivo' => ''];
}

function dashboardCircuitoDatosEnConexion(mysqli $db, array $previsita, ?array $presupuesto, array $jornales): array
{
    $id = (int)$previsita['id_previsita'];
    $idPresupuesto = (int)($presupuesto['id_presupuesto'] ?? 0);
    $hoy = date('Y-m-d');
    $periodoJornales = $jornales['periodo'];
    if ($jornales['obra'] !== null && $periodoJornales['inicio'] !== null) {
        $obra = ['fecha_finalizacion' => $periodoJornales['fin_informada'] ? $periodoJornales['fin'] : null];
        $inicioHistorico = $periodoJornales['inicio'];
    } else {
        $obra = dashboardSeguimientoEjecutarFilas($db, 'SELECT fecha_finalizacion FROM seguimiento_obras WHERE id_previsita = ?', 'i', [$id])[0] ?? null;
        $inicioHistorico = $obra !== null ? seguimientoJornalesFechaInicioEnConexion($db, $id) : null;
    }
    $ejecucion = dashboardCircuitoEjecucion($obra, $inicioHistorico, $hoy);
    $comercial = '';
    $comercialPresupuesto = '';
    $historial = [];
    $doc = [];
    $primeraOc = null;
    $ocActiva = null;
    $tieneOcValida = false;
    if ($idPresupuesto > 0) {
        $modo = obtenerModoActivoCircuitoComercialPresupuestosLock($db);
        $doc = dashboardSeguimientoEjecutarFilas($db, '
            SELECT p.estado_comercial_smtp, p.estado_comercial_simulacion,
                   (SELECT MIN(d.created_at) FROM presupuesto_documentos_emitidos d WHERE d.id_presupuesto = p.id_presupuesto) AS primera_emision,
                   (SELECT d.id_documento_emitido FROM presupuesto_documentos_emitidos d WHERE d.id_presupuesto = p.id_presupuesto
                    ORDER BY d.created_at DESC, d.id_documento_emitido DESC LIMIT 1) AS id_documento_emitido
            FROM presupuestos p WHERE p.id_presupuesto = ?', 'i', [$idPresupuesto])[0] ?? [];
        $historial = dashboardSeguimientoEjecutarFilas($db, "
            SELECT h.id_documento_emitido, h.accion, h.estado_resultante, h.created_at,
                   (e.id_envio IS NOT NULL) AS envio_valido
            FROM presupuesto_historial_comercial h
            LEFT JOIN presupuesto_documentos_emitidos_envios e ON e.id_envio = h.id_envio
               AND e.id_previsita = h.id_previsita AND e.id_presupuesto = h.id_presupuesto
               AND e.id_documento_emitido = h.id_documento_emitido AND e.modo_envio = h.modo_circuito
               AND ((e.modo_envio = 'smtp' AND e.estado_envio = 'enviado') OR (e.modo_envio = 'simulacion' AND e.estado_envio = 'simulado'))
            WHERE h.id_previsita = ? AND h.id_presupuesto = ? AND h.modo_circuito = ?
            ORDER BY h.created_at, h.id_historial_comercial", 'iis', [$id, $idPresupuesto, $modo]);
        $campoHistorial = 'ultimo_estado_historial_comercial_' . $modo;
        $presupuesto[$campoHistorial] = $historial ? end($historial)['estado_resultante'] : null;
        $comercial = obtenerEstadoComercialActivoDesdePresupuesto($presupuesto + $doc, $modo);
        $historial = array_filter($historial, static fn(array $evento): bool =>
            (int)$evento['id_documento_emitido'] === (int)($doc['id_documento_emitido'] ?? 0));
        // La etapa Presupuesto solo admite el historial correspondiente al documento de referencia o sin documento asociado.
        $presupuesto[$campoHistorial] = $historial ? end($historial)['estado_resultante'] : null;
        $comercialPresupuesto = obtenerEstadoComercialActivoDesdePresupuesto($presupuesto + $doc, $modo);

        // Misma seleccion de OC activa que en el dominio, con la primera carga del presupuesto disponible en la misma lectura.
        $ordenes = dashboardSeguimientoEjecutarFilas($db, '
            SELECT id_orden_compra, estado, created_at FROM ordenes_compra WHERE id_presupuesto = ? AND id_previsita = ?
            ORDER BY updated_at DESC, created_at DESC, id_orden_compra DESC', 'ii', [$idPresupuesto, $id]);
        foreach ($ordenes as $orden) {
            $fecha = dashboardCircuitoFecha($orden['created_at']);
            if ($fecha !== null && ($primeraOc === null || $fecha < $primeraOc)) {
                $primeraOc = $fecha;
            }
            $estadoOrden = strtolower(trim((string)$orden['estado']));
            $tieneOcValida = $tieneOcValida || validarEstadoOrdenCompraPersistible($estadoOrden);
            if ($ocActiva === null && in_array($estadoOrden, ['cargada', 'observada'], true)) {
                $ocActiva = $orden;
            }
        }
    }

    $oc = resolverEstadoOrdenCompraCalculado($comercial, $ocActiva);
    $estado = dashboardCircuitoEstado($previsita, $presupuesto, $comercial, $oc, $obra, $ejecucion);
    $visita = normalizarEstadoWorkflowPrevisita($previsita['estado_visita']);
    $alta = dashboardCircuitoFecha($previsita['log_alta']);
    $ciclo = dashboardCircuitoComercial($historial, $comercial, $hoy);
    $aprobacion = $comercial === 'APROBADO' ? $ciclo['fin'] : null;

    return [
        'estado' => $estado,
        'pedidos_habilitados' => $ocActiva !== null,
        'etapas' => [
            'previsita' => dashboardCircuitoEtapa($alta, null, match ($visita) {
                'PROGRAMADA', 'REPROGRAMADA', 'EJECUTADA', 'VENCIDA' => 'Finalizada',
                'CANCELADA' => 'Cancelada', default => $alta === null ? 'N/D' : 'Pendiente',
            }, $hoy, 'Sin fecha histórica confiable de primera programación.'),
            'visita' => dashboardCircuitoEtapa(null, null, match ($visita) {
                'EJECUTADA' => 'Finalizada', 'CANCELADA' => 'Cancelada', default => 'Pendiente',
            }, $hoy, 'Sin fechas efectivas de visita registradas.'),
            'presupuesto' => dashboardCircuitoPresupuesto($presupuesto, $doc, $comercialPresupuesto, $tieneOcValida, $hoy),
            'comercial' => $ciclo,
            'oc' => dashboardCircuitoEtapa($aprobacion, $primeraOc, $primeraOc !== null ? 'Finalizada' : ($aprobacion !== null ? 'En curso' : 'Pendiente'),
                $hoy, 'Primera carga del presupuesto vigente. La OC activa puede ser un reemplazo.'),
            'ejecucion' => $ejecucion,
        ],
    ];
}
