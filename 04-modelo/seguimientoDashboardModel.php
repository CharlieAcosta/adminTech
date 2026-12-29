<?php

// Composicion READ-ONLY de los datos reales del Panel de analitica de Seguimiento.
// No escribe en la base ni genera HTML: devuelve solo datos.
// Cantidad de consultas constante (sin N+1): previsita, presupuesto vigente, lineas de
// materiales, lineas de mano de obra, pedidos confirmados, snapshot, autorizaciones y
// catalogo de unidades de materiales adicionales.
// Jornales utilizados (ETAPA 3): los calcula seguimientoJornalesModel.php (solo lectura, constante de
// consultas) y se adjuntan en 'jornales_analitica'; la clave 'jornales' conserva el detalle presupuestado.

require_once __DIR__ . '/conectDB.php';
require_once __DIR__ . '/schemaIntrospectionModel.php';
require_once __DIR__ . '/presupuestoGeneradoModel.php';
require_once __DIR__ . '/seguimientoJornalesModel.php';
require_once __DIR__ . '/seguimientoDashboardCircuitoModel.php';

if (!function_exists('dashboardSeguimientoRedondearCantidad')) {
    function dashboardSeguimientoRedondearCantidad($valor): float
    {
        return round((float)$valor, 4);
    }
}

if (!function_exists('dashboardSeguimientoSaldoExcedido')) {
    // Saldo = max(presupuestado - solicitado, 0); Excedido = max(solicitado - presupuestado, 0).
    // Sin solicitado conocido (historial incompleto) ambos son null: no se infiere ni se convierte en cero.
    function dashboardSeguimientoSaldoExcedido(float $presupuestado, ?float $solicitado): array
    {
        if ($solicitado === null) {
            return ['saldo' => null, 'excedido' => null];
        }

        $diferenciaBase = dashboardSeguimientoRedondearCantidad($presupuestado - $solicitado);

        return [
            'saldo' => $diferenciaBase > 0 ? $diferenciaBase : 0.0,
            'excedido' => $diferenciaBase < 0 ? dashboardSeguimientoRedondearCantidad(abs($diferenciaBase)) : 0.0,
        ];
    }
}

if (!function_exists('dashboardSeguimientoImportesSaldoExcedido')) {
    // Valoriza Saldo/Excedido con el valor unitario historico efectivo de la linea
    // (importe_presupuestado = subtotal_fila / presupuestado, ya incluye el % extra). Nunca usa el catalogo.
    // Se calcula importe * cantidad / presupuestado (equivale a cantidad * valor unitario sin error intermedio).
    // null si no hay base historica (sin saldo/excedido conocido, importe inexistente o presupuestado <= 0);
    // un importe historico real de 0 produce 0, no null.
    function dashboardSeguimientoImportesSaldoExcedido(float $presupuestado, ?float $saldo, ?float $excedido, ?float $importePresupuestado): array
    {
        if ($saldo === null || $excedido === null || $importePresupuestado === null || $presupuestado <= 0) {
            return ['saldo_importe' => null, 'excedido_importe' => null];
        }

        return [
            'saldo_importe' => round($importePresupuestado * $saldo / $presupuestado, 2),
            'excedido_importe' => round($importePresupuestado * $excedido / $presupuestado, 2),
        ];
    }
}

if (!function_exists('dashboardSeguimientoResumenJornales')) {
    /**
     * Resumen presupuestado / utilizado de Jornales (D9 + 10.1). Se calcula con precision completa y se redondea
     * unicamente al armar la respuesta (jornales 4 decimales, porcentaje 1, importes 2). La diferencia no usa
     * dashboardSeguimientoSaldoExcedido porque ese helper, compartido con Materiales, redondea antes de valorizar.
     * Saldo = max(presupuestados - utilizados, 0); Excedido = max(utilizados - presupuestados, 0);
     * porcentaje = utilizados / presupuestados * 100 (no aplicable con presupuesto cero).
     * Sin utilizados conocidos (calculo no disponible) no se informa saldo, excedido ni porcentaje: no se asume cero.
     *
     * Valorizacion (estimacion a valores del presupuesto, no es costo salarial): saldo y excedido se valorizan al
     * jornal promedio PONDERADO de las lineas incluidas (importe presupuestado / jornales presupuestados), con la
     * misma valorizacion que Materiales (sin redondear el unitario ni las cantidades antes de multiplicar).
     * Los pendientes no intervienen.
     * Importe desconocido o negativo, o presupuesto sin jornales => null (N/D); un importe real de 0 produce 0.
     */
    function dashboardSeguimientoResumenJornales(float $presupuestados, ?float $utilizados, ?float $importePresupuestado = null): array
    {
        $saldo = null;
        $excedido = null;
        if ($utilizados !== null) {
            $diferencia = $presupuestados - $utilizados;
            // Solo ruido de coma flotante (p. ej. al sumar tercios); no es un redondeo de negocio.
            if (abs($diferencia) < 1e-9) {
                $diferencia = 0.0;
            }
            $saldo = $diferencia > 0 ? $diferencia : 0.0;
            $excedido = $diferencia < 0 ? -$diferencia : 0.0;
        }
        if ($importePresupuestado !== null && (!is_finite($importePresupuestado) || $importePresupuestado < 0)) {
            $importePresupuestado = null;
        }
        $importes = dashboardSeguimientoImportesSaldoExcedido($presupuestados, $saldo, $excedido, $importePresupuestado);
        $redondear = static fn(?float $v): ?float => $v === null ? null : dashboardSeguimientoRedondearCantidad($v);
        $minimo = static fn(?float $v): bool => $v !== null && seguimientoJornalesMenorAlMinimo($v);

        return [
            'presupuestados' => dashboardSeguimientoRedondearCantidad($presupuestados),
            'utilizados' => $redondear($utilizados),
            'saldo' => $redondear($saldo),
            'excedido' => $redondear($excedido),
            // Positivos que a 4 decimales se verian como 0: se informan para no mostrar un cero enganoso.
            'menor_al_minimo' => [
                'utilizados' => $minimo($utilizados),
                'saldo' => $minimo($saldo),
                'excedido' => $minimo($excedido),
            ],
            'porcentaje' => ($utilizados !== null && $presupuestados > 0)
                ? round($utilizados / $presupuestados * 100, 1)
                : null,
            'estado_consumo' => $utilizados === null
                ? null
                : ($excedido > 0 ? 'excedido' : 'dentro'),
            'importe_presupuestado' => $importePresupuestado === null ? null : round($importePresupuestado, 2),
            // Solo informativo (redondeado para mostrar): los importes se calculan desde el importe total.
            'valor_promedio_jornal' => ($importePresupuestado !== null && $presupuestados > 0)
                ? round($importePresupuestado / $presupuestados, 2)
                : null,
            'saldo_importe' => $importes['saldo_importe'],
            'excedido_importe' => $importes['excedido_importe'],
        ];
    }
}

if (!function_exists('dashboardSeguimientoEjecutarFilas')) {
    // Ejecuta una consulta preparada y devuelve todas las filas asociativas.
    function dashboardSeguimientoEjecutarFilas(mysqli $db, string $sql, string $tipos = '', array $params = []): array
    {
        $stmt = mysqli_prepare($db, $sql);
        if (!$stmt) {
            throw new RuntimeException('No se pudo preparar la consulta del Panel.');
        }

        if ($tipos !== '') {
            mysqli_stmt_bind_param($stmt, $tipos, ...$params);
        }

        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            throw new RuntimeException('No se pudo ejecutar la consulta del Panel.');
        }

        $res = mysqli_stmt_get_result($stmt);
        $filas = [];
        while ($res && ($fila = mysqli_fetch_assoc($res))) {
            $filas[] = $fila;
        }
        mysqli_stmt_close($stmt);

        return $filas;
    }
}

if (!function_exists('dashboardSeguimientoDiasTranscurridos')) {
    // Dias calendario entre DATE(log_alta) y hoy. null si la fecha es invalida o futura.
    function dashboardSeguimientoDiasTranscurridos(?string $logAlta): ?int
    {
        $logAlta = trim((string)$logAlta);
        if ($logAlta === '' || strpos($logAlta, '0000-00-00') === 0) {
            return null;
        }

        $timestamp = strtotime($logAlta);
        if ($timestamp === false) {
            return null;
        }

        $inicio = new DateTime(date('Y-m-d', $timestamp));
        $hoy = new DateTime(date('Y-m-d'));
        if ($inicio > $hoy) {
            return null;
        }

        return (int)$inicio->diff($hoy)->days;
    }
}

if (!function_exists('dashboardSeguimientoEstadoMaterial')) {
    // Estados defendibles hoy: sin_pedido / dentro / excedido / adicional (sin umbrales).
    function dashboardSeguimientoEstadoMaterial(float $presupuestado, ?float $solicitado, bool $esAdicional): string
    {
        if ($esAdicional) {
            return 'adicional';
        }
        if ($solicitado === null) {
            return 'nd';
        }

        $tolerancia = 0.00005;
        if ($solicitado <= $tolerancia) {
            return 'sin_pedido';
        }
        if ($presupuestado <= $tolerancia) {
            return 'adicional';
        }

        return $solicitado > $presupuestado + $tolerancia ? 'excedido' : 'dentro';
    }
}

if (!function_exists('dashboardSeguimientoUnidadesCatalogo')) {
    // Unidad vigente del catalogo para una lista de id_material (una sola consulta).
    function dashboardSeguimientoUnidadesCatalogo(mysqli $db, array $idsMaterial): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsMaterial), static fn($id) => $id > 0)));
        if (!$ids) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $filas = dashboardSeguimientoEjecutarFilas(
            $db,
            "SELECT id_material, unidad_venta FROM materiales WHERE id_material IN ($placeholders)",
            str_repeat('i', count($ids)),
            $ids
        );

        $mapa = [];
        foreach ($filas as $fila) {
            $unidad = trim((string)($fila['unidad_venta'] ?? ''));
            $mapa[(int)$fila['id_material']] = $unidad !== '' ? $unidad : '';
        }

        return $mapa;
    }
}

if (!function_exists('obtenerDatosDashboardSeguimientoEnConexion')) {
    /**
     * @return array|null null si la previsita no existe (o esta eliminada, igual que el listado).
     */
    function obtenerDatosDashboardSeguimientoEnConexion(mysqli $db, int $idPrevisita): ?array
    {
        if ($idPrevisita <= 0) {
            return null;
        }

        $previsitas = dashboardSeguimientoEjecutarFilas(
            $db,
            'SELECT id_previsita, razon_social, cuit, log_alta, estado_visita FROM previsitas WHERE id_previsita = ? LIMIT 1',
            'i',
            [$idPrevisita]
        );
        $previsita = $previsitas[0] ?? null;
        if (!$previsita || strtoupper(trim((string)($previsita['estado_visita'] ?? ''))) === 'ELIMINADA') {
            return null;
        }

        // Presupuesto vigente: misma funcion que usa el circuito de Pedido de Materiales
        // (ORDER BY version DESC, created_at DESC, id_presupuesto DESC).
        $vigente = obtenerPresupuestoVigentePorPrevisitaEnConexion($db, $idPrevisita);
        $idPresupuesto = (int)($vigente['id_presupuesto'] ?? 0);

        $presupuestoVisible = 'Sin presupuesto';
        $monto = ['valor' => null, 'moneda' => ''];
        if ($idPresupuesto > 0) {
            $cabecera = dashboardSeguimientoEjecutarFilas(
                $db,
                'SELECT codigo, total_mostrado, moneda FROM presupuestos WHERE id_presupuesto = ? LIMIT 1',
                'i',
                [$idPresupuesto]
            )[0] ?? [];

            $codigo = trim((string)($cabecera['codigo'] ?? ''));
            $presupuestoVisible = $codigo !== '' ? $codigo : '#' . $idPresupuesto;
            $monto = [
                'valor' => isset($cabecera['total_mostrado']) && $cabecera['total_mostrado'] !== null
                    ? round((float)$cabecera['total_mostrado'], 2)
                    : null,
                'moneda' => strtoupper(trim((string)($cabecera['moneda'] ?? ''))),
            ];
        }

        $logAlta = trim((string)($previsita['log_alta'] ?? ''));
        $timestampAlta = $logAlta !== '' ? strtotime($logAlta) : false;
        $inicio = ($timestampAlta !== false && strpos($logAlta, '0000-00-00') !== 0)
            ? date('d/m/Y', $timestampAlta)
            : null;

        $materiales = [];
        $jornales = [];
        $jornalesPresupuestadosRaw = 0.0;
        $importeJornalesPresupuestado = 0.0;
        $importeJornalesCompleto = true;
        $pedidosInfo = [
            'confirmados' => 0,
            'otro_presupuesto' => 0,
            'sin_historial_formal' => [],
        ];
        $lineasMaterial = [];
        $solicitadoPorClave = [];
        $historialKpiSuficiente = false;

        if ($idPresupuesto > 0) {
            $ordenMaterial = columna_existe($db, 'presupuesto_tarea_material', 'orden') ? 'ptm.orden ASC, ' : '';
            $lineasMaterial = dashboardSeguimientoEjecutarFilas(
                $db,
                "
                SELECT ptm.id_ptm, ptm.id_material, ptm.nombre_material, ptm.cantidad,
                       ptm.subtotal_fila, pt.incluir_en_total,
                       pt.nro AS tarea_nro,
                       COALESCE(NULLIF(TRIM(ptm.unidad_venta), ''), NULLIF(TRIM(m.unidad_venta), '')) AS unidad
                FROM presupuesto_tarea_material ptm
                INNER JOIN presupuesto_tareas pt ON pt.id_presu_tarea = ptm.id_presu_tarea
                LEFT JOIN materiales m ON m.id_material = ptm.id_material
                WHERE pt.id_presupuesto = ?
                ORDER BY pt.nro ASC, {$ordenMaterial}ptm.id_ptm ASC
                ",
                'i',
                [$idPresupuesto]
            );

            $ordenManoObra = columna_existe($db, 'presupuesto_tarea_mano_obra', 'orden') ? 'mo.orden ASC, ' : '';
            $lineasManoObra = dashboardSeguimientoEjecutarFilas(
                $db,
                "
                SELECT mo.id_ptmo, mo.id_jornal, mo.nombre_jornal, mo.cantidad, mo.dias,
                       mo.subtotal_fila,
                       pt.nro AS tarea_nro
                FROM presupuesto_tarea_mano_obra mo
                INNER JOIN presupuesto_tareas pt ON pt.id_presu_tarea = mo.id_presu_tarea
                WHERE pt.id_presupuesto = ?
                  AND pt.incluir_en_total <> 0
                ORDER BY pt.nro ASC, {$ordenManoObra}mo.id_ptmo ASC
                ",
                'i',
                [$idPresupuesto]
            );

            // D9: solo tareas incluidas en el total del presupuesto vigente (incluir_en_total, NOT NULL DEFAULT 1:
            // el mismo criterio con que presupuestoGeneradoModel acumula el total de la cabecera).
            foreach ($lineasManoObra as $linea) {
                $personas = dashboardSeguimientoRedondearCantidad($linea['cantidad'] ?? 0);
                $dias = (int)($linea['dias'] ?? 0);
                $jornalesPresupuestadosRaw += $personas * $dias;
                if (isset($linea['subtotal_fila'])) {
                    $importeJornalesPresupuestado += (float)$linea['subtotal_fila'];
                } else {
                    $importeJornalesCompleto = false;
                }
                $jornales[] = [
                    'jornal' => trim((string)($linea['nombre_jornal'] ?? '')),
                    'tarea_nro' => (int)($linea['tarea_nro'] ?? 0) > 0 ? (int)$linea['tarea_nro'] : null,
                    'personas' => $personas,
                    'dias' => $dias,
                    'jornales' => dashboardSeguimientoRedondearCantidad($personas * $dias),
                    // Snapshot historico de la linea (sin utilidad/otros); null si no existe.
                    'importe_presupuestado' => isset($linea['subtotal_fila']) ? round((float)$linea['subtotal_fila'], 2) : null,
                ];
            }

            // Pedidos confirmados (persistencia formal). El snapshot editable NO se cuenta como solicitado.
            $adicionalesConfirmados = [];
            $numerosConfirmados = [];
            $confirmadosDeTodosLosPresupuestos = [];
            $pedidosDisponibles = tabla_existe($db, 'pedido_materiales_pedidos') && tabla_existe($db, 'pedido_materiales_pedido_detalles');
            if ($pedidosDisponibles) {
                $cabeceras = dashboardSeguimientoEjecutarFilas(
                    $db,
                    "SELECT numero_pedido, id_presupuesto FROM pedido_materiales_pedidos WHERE id_previsita = ? AND estado = 'confirmado'",
                    'i',
                    [$idPrevisita]
                );
                foreach ($cabeceras as $cabecera) {
                    $confirmadosDeTodosLosPresupuestos[(int)$cabecera['numero_pedido']] = true;
                    if ((int)$cabecera['id_presupuesto'] === $idPresupuesto) {
                        $numerosConfirmados[(int)$cabecera['numero_pedido']] = true;
                    } else {
                        $pedidosInfo['otro_presupuesto']++;
                    }
                }
                $pedidosInfo['confirmados'] = count($numerosConfirmados);

                $detalles = dashboardSeguimientoEjecutarFilas(
                    $db,
                    "
                    SELECT d.tipo_fila, d.id_material, d.tarea_nro,
                           MAX(d.material_texto) AS material_texto,
                           SUM(CASE WHEN d.estado_autorizacion IN ('sin_solicitud', 'autorizada') THEN d.cantidad_pedido ELSE 0 END) AS cantidad_kpi,
                           SUM(d.cantidad_pedido) AS cantidad
                    FROM pedido_materiales_pedido_detalles d
                    INNER JOIN pedido_materiales_pedidos p
                            ON p.id_pedido_materiales_pedido = d.id_pedido_materiales_pedido
                    WHERE p.id_previsita = ?
                      AND p.id_presupuesto = ?
                      AND p.estado = 'confirmado'
                    GROUP BY d.tipo_fila, d.id_material, d.tarea_nro
                    ",
                    'ii',
                    [$idPrevisita, $idPresupuesto]
                );
                foreach ($detalles as $detalle) {
                    $tareaNro = $detalle['tarea_nro'] !== null ? (int)$detalle['tarea_nro'] : 0;
                    $clave = (int)$detalle['id_material'] . '|' . $tareaNro;
                    if ((string)$detalle['tipo_fila'] === 'presupuestado') {
                        $solicitadoPorClave[$clave] = [
                            'cantidad' => dashboardSeguimientoRedondearCantidad($detalle['cantidad']),
                            'cantidad_kpi' => $detalle['cantidad_kpi'],
                            'material' => trim((string)$detalle['material_texto']),
                            'id_material' => (int)$detalle['id_material'],
                            'usada' => false,
                        ];
                    } else {
                        $adicionalesConfirmados[] = $detalle;
                    }
                }
            }

            // Deteccion generica de pedidos realizados sin persistencia formal (legacy):
            // el snapshot avanzo el pedido activo (N) => los pedidos 1..N-1 ya fueron realizados.
            // Si alguno no figura como pedido confirmado, el historial formal es incompleto.
            if (tabla_existe($db, 'pedido_materiales_snapshots')) {
                $snapshot = dashboardSeguimientoEjecutarFilas(
                    $db,
                    'SELECT pedido_activo, finalizado FROM pedido_materiales_snapshots WHERE id_previsita = ? LIMIT 1',
                    'i',
                    [$idPrevisita]
                )[0] ?? null;
                $pedidoActivo = $snapshot ? (int)$snapshot['pedido_activo'] : 1;
                // Para el KPI, un ciclo de otro presupuesto prueba que existio, pero no aporta cantidades.
                $ultimoEsperado = $pedidoActivo - (empty($snapshot['finalizado']) ? 1 : 0);
                $historialKpiSuficiente = $pedidosDisponibles && $pedidoActivo >= 1;
                for ($numero = 1; $numero <= $ultimoEsperado; $numero++) {
                    if (!isset($confirmadosDeTodosLosPresupuestos[$numero])) {
                        $historialKpiSuficiente = false;
                        break;
                    }
                }
                for ($numero = 1; $numero < $pedidoActivo; $numero++) {
                    if (!isset($numerosConfirmados[$numero])) {
                        $pedidosInfo['sin_historial_formal'][] = $numero;
                    }
                }
            }
            $historialIncompleto = !empty($pedidosInfo['sin_historial_formal']);

            foreach ($lineasMaterial as $linea) {
                $idMaterial = (int)$linea['id_material'];
                $tareaNro = $linea['tarea_nro'] !== null ? (int)$linea['tarea_nro'] : 0;
                $clave = $idMaterial . '|' . $tareaNro;
                $presupuestado = dashboardSeguimientoRedondearCantidad($linea['cantidad'] ?? 0);

                if ($historialIncompleto) {
                    $solicitado = null;
                } else {
                    $solicitado = isset($solicitadoPorClave[$clave]) ? $solicitadoPorClave[$clave]['cantidad'] : 0.0;
                    if (isset($solicitadoPorClave[$clave])) {
                        $solicitadoPorClave[$clave]['usada'] = true;
                    }
                }

                $estado = dashboardSeguimientoEstadoMaterial($presupuestado, $solicitado, false);
                $saldoExcedido = dashboardSeguimientoSaldoExcedido($presupuestado, $solicitado);
                $importePresupuestado = isset($linea['subtotal_fila']) ? round((float)$linea['subtotal_fila'], 2) : null;
                $importesSaldoExcedido = dashboardSeguimientoImportesSaldoExcedido(
                    $presupuestado,
                    $saldoExcedido['saldo'],
                    $saldoExcedido['excedido'],
                    $importePresupuestado
                );
                $materiales[] = [
                    'material' => trim((string)($linea['nombre_material'] ?? '')),
                    'tarea_nro' => (int)($linea['tarea_nro'] ?? 0) > 0 ? (int)$linea['tarea_nro'] : null,
                    'unidad' => trim((string)($linea['unidad'] ?? '')),
                    'presupuestado' => $presupuestado,
                    'solicitado' => $solicitado,
                    'saldo' => $saldoExcedido['saldo'],
                    'excedido' => $saldoExcedido['excedido'],
                    'porcentaje' => ($solicitado !== null && $presupuestado > 0)
                        ? round($solicitado / $presupuestado * 100, 1)
                        : null,
                    // Snapshot historico de la linea (sin utilidad/otros); null si no existe.
                    'importe_presupuestado' => $importePresupuestado,
                    'saldo_importe' => $importesSaldoExcedido['saldo_importe'],
                    'excedido_importe' => $importesSaldoExcedido['excedido_importe'],
                    'estado' => $estado,
                    'adicional' => $estado === 'adicional',
                ];
            }

            // Lo confirmado que no tiene linea vigente en el presupuesto (agregados, o lineas
            // presupuestadas que ya no existen) se informa como adicional, sin descartarlo.
            if (!$historialIncompleto) {
                $extras = [];
                foreach ($adicionalesConfirmados as $detalle) {
                    $extras[] = [
                        'id_material' => (int)$detalle['id_material'],
                        'material' => trim((string)$detalle['material_texto']),
                        'tarea_nro' => $detalle['tarea_nro'],
                        'cantidad' => dashboardSeguimientoRedondearCantidad($detalle['cantidad']),
                    ];
                }
                foreach ($solicitadoPorClave as $item) {
                    if (!$item['usada']) {
                        $extras[] = [
                            'id_material' => $item['id_material'],
                            'material' => $item['material'],
                            'tarea_nro' => null,
                            'cantidad' => $item['cantidad'],
                        ];
                    }
                }

                $unidades = dashboardSeguimientoUnidadesCatalogo($db, array_column($extras, 'id_material'));
                foreach ($extras as $extra) {
                    $saldoExcedido = dashboardSeguimientoSaldoExcedido(0.0, $extra['cantidad']);
                    $materiales[] = [
                        'material' => $extra['material'],
                        'tarea_nro' => null,
                        'unidad' => $unidades[$extra['id_material']] ?? '',
                        'presupuestado' => 0.0,
                        'solicitado' => $extra['cantidad'],
                        'saldo' => $saldoExcedido['saldo'],
                        'excedido' => $saldoExcedido['excedido'],
                        'porcentaje' => null,
                        // Sin linea ni snapshot de precio en el presupuesto: no hay importe presupuestado
                        // ni base historica para valorizar saldo/excedido (no se usa el catalogo actual).
                        'importe_presupuestado' => null,
                        'saldo_importe' => null,
                        'excedido_importe' => null,
                        'estado' => 'adicional',
                        'adicional' => true,
                    ];
                }
            }
        }

        // Autorizaciones: pendientes = estado ACTUAL del snapshot; resueltas = tabla formal.
        $pendientes = 0;
        if (tabla_existe($db, 'pedido_materiales_snapshots') && tabla_existe($db, 'pedido_materiales_snapshot_detalles')) {
            $fila = dashboardSeguimientoEjecutarFilas(
                $db,
                "
                SELECT COUNT(*) AS total
                FROM pedido_materiales_snapshots s
                INNER JOIN pedido_materiales_snapshot_detalles d
                        ON d.id_pedido_materiales_snapshot = s.id_pedido_materiales_snapshot
                WHERE s.id_previsita = ?
                  AND d.estado_autorizacion = 'pendiente'
                ",
                'i',
                [$idPrevisita]
            )[0] ?? [];
            $pendientes = (int)($fila['total'] ?? 0);
        }

        $autorizadas = 0;
        $rechazadas = 0;
        if (tabla_existe($db, 'pedido_materiales_autorizaciones')) {
            $filas = dashboardSeguimientoEjecutarFilas(
                $db,
                'SELECT estado_autorizacion, COUNT(*) AS total FROM pedido_materiales_autorizaciones WHERE id_previsita = ? GROUP BY estado_autorizacion',
                'i',
                [$idPrevisita]
            );
            foreach ($filas as $fila) {
                if ((string)$fila['estado_autorizacion'] === 'autorizada') {
                    $autorizadas = (int)$fila['total'];
                } elseif ((string)$fila['estado_autorizacion'] === 'rechazada') {
                    $rechazadas = (int)$fila['total'];
                }
            }
        }

        // Jornales utilizados (ETAPA 3): solo lectura y fail-soft; un fallo aqui no afecta al resto del Panel.
        if ($idPresupuesto > 0) {
            $jornalesAnalitica = seguimientoJornalesCalcularEnConexion($db, $idPrevisita);
        } else {
            $jornalesAnalitica = seguimientoJornalesRespuestaBase('sin_presupuesto', seguimientoJornalesMensajeEstado('sin_presupuesto'));
        }
        $jornalesAnalitica['presupuestado'] = $idPresupuesto > 0
            ? [
                'jornales' => dashboardSeguimientoRedondearCantidad($jornalesPresupuestadosRaw),
                'importe' => $importeJornalesCompleto ? round($importeJornalesPresupuestado, 2) : null,
                'lineas' => count($jornales),
            ]
            : null;
        $jornalesAnalitica['resumen'] = $idPresupuesto > 0
            ? dashboardSeguimientoResumenJornales(
                $jornalesPresupuestadosRaw,
                $jornalesAnalitica['disponible'] ? $jornalesAnalitica['utilizados_exactos'] : null,
                $jornalesAnalitica['presupuestado']['importe']
            )
            : null;
        unset($jornalesAnalitica['utilizados_exactos']);

        try {
            $circuito = dashboardCircuitoDatosEnConexion($db, $previsita,
                $idPresupuesto > 0 ? $vigente : null, $jornalesAnalitica);
        } catch (Throwable $errorCircuito) {
            error_log('Panel de Seguimiento - circuito: ' . $errorCircuito->getMessage());
            $circuito = [
                'estado' => ['etiqueta' => 'N/D', 'secundario' => '', 'motivo' => 'No se pudo consultar el circuito.'],
                'pedidos_habilitados' => null,
                'etapas' => [],
            ];
        }

        return [
            'identificacion' => [
                'id_previsita' => (int)$previsita['id_previsita'],
                'cliente' => trim((string)($previsita['razon_social'] ?? '')),
                'cuit' => trim((string)($previsita['cuit'] ?? '')),
                'presupuesto' => $presupuestoVisible,
                'tiene_presupuesto' => $idPresupuesto > 0,
                'estado_actual' => $circuito['estado'],
            ],
            'kpis' => [
                'inicio' => $inicio,
                'dias_transcurridos' => dashboardSeguimientoDiasTranscurridos($logAlta),
                'monto_presupuestado' => $monto,
                'materiales_solicitados' => dashboardCircuitoMateriales($lineasMaterial, $solicitadoPorClave,
                    $historialKpiSuficiente, $circuito['pedidos_habilitados']),
            ],
            'etapas' => $circuito['etapas'],
            'materiales' => $materiales,
            'materiales_meta' => [
                'pedidos_confirmados' => $pedidosInfo['confirmados'],
                'pedidos_otro_presupuesto' => $pedidosInfo['otro_presupuesto'],
                'sin_historial_formal' => $pedidosInfo['sin_historial_formal'],
            ],
            'jornales' => $jornales,
            'jornales_analitica' => $jornalesAnalitica,
            'autorizaciones' => [
                'pendientes' => $pendientes,
                'autorizadas' => $autorizadas,
                'rechazadas' => $rechazadas,
            ],
        ];
    }
}

if (!function_exists('obtenerDatosDashboardSeguimiento')) {
    function obtenerDatosDashboardSeguimiento(int $idPrevisita): ?array
    {
        $db = conectDB();
        if (!$db) {
            throw new RuntimeException('No se pudo abrir la conexion del Panel.');
        }

        mysqli_set_charset($db, 'utf8mb4');

        try {
            return obtenerDatosDashboardSeguimientoEnConexion($db, $idPrevisita);
        } finally {
            mysqli_close($db);
        }
    }
}

// ---------------------------------------------------------------------------------------------
// v2.1: proyeccion operativa del Panel (sin informacion monetaria) para los perfiles que no ven importes.
// Lista BLANCA explicita por esquema: solo se transmiten los campos enumerados. Un campo nuevo (monetario o no) que se
// agregue a la respuesta completa NO llega a los perfiles inferiores hasta que se incorpore aqui de forma deliberada.
// Se aplica DESPUES de calcular la respuesta completa: no altera ninguna funcion matematica ni el modelo hibrido.
// Los campos monetarios omitidos NO se reemplazan por cero, null, N/D ni cadenas vacias: estan ausentes.
// ---------------------------------------------------------------------------------------------

if (!function_exists('dashboardSeguimientoProyectarPorEsquema')) {
    /**
     * Esquema: true = escalar o null; 'lista' = lista de escalares; ['*' => esquema] = cada elemento de una coleccion;
     * array asociativo = solo las claves enumeradas. Un valor que no corresponde al esquema se omite (no se copia).
     * Un objeto opcional ausente (null) se conserva como null.
     *
     * @param bool $incluir se pone en false si el valor debe omitirse
     * @return mixed
     */
    function dashboardSeguimientoProyectarPorEsquema($valor, $esquema, bool &$incluir = true)
    {
        $incluir = true;

        if ($esquema === true) {
            if (is_scalar($valor) || $valor === null) {
                return $valor;
            }
            $incluir = false;

            return null;
        }
        if ($esquema === 'lista') {
            if (!is_array($valor)) {
                $incluir = false;

                return null;
            }

            return array_values(array_filter($valor, static fn($v): bool => is_scalar($v) || $v === null));
        }
        if (!is_array($esquema)) {
            $incluir = false;

            return null;
        }
        if ($valor === null) {
            return null;
        }
        if (!is_array($valor)) {
            $incluir = false;

            return null;
        }

        $salida = [];
        if (array_key_exists('*', $esquema)) {
            foreach ($valor as $clave => $elemento) {
                $incluirElemento = true;
                $proyectado = dashboardSeguimientoProyectarPorEsquema($elemento, $esquema['*'], $incluirElemento);
                if ($incluirElemento) {
                    $salida[$clave] = $proyectado;
                }
            }

            return $salida;
        }
        foreach ($esquema as $clave => $subesquema) {
            if (!array_key_exists($clave, $valor)) {
                continue;
            }
            $incluirClave = true;
            $proyectado = dashboardSeguimientoProyectarPorEsquema($valor[$clave], $subesquema, $incluirClave);
            if ($incluirClave) {
                $salida[$clave] = $proyectado;
            }
        }

        return $salida;
    }
}

if (!function_exists('dashboardSeguimientoEsquemaOperativo')) {
    // Campos del Panel autorizados para perfiles sin permiso de importes (ver proyectarDashboardSeguimientoOperativo).
    function dashboardSeguimientoEsquemaOperativo(): array
    {
        return [
            'identificacion' => [
                'id_previsita' => true, 'cliente' => true, 'cuit' => true, 'presupuesto' => true, 'tiene_presupuesto' => true,
                'estado_actual' => ['etiqueta' => true, 'secundario' => true, 'motivo' => true],
            ],
            'kpis' => [
                'inicio' => true,
                'dias_transcurridos' => true,
                'materiales_solicitados' => ['valor' => true, 'estado' => true, 'motivo' => true],
            ],
            'etapas' => ['*' => ['inicio' => true, 'fin' => true, 'dias' => true, 'estado' => true, 'motivo' => true]],
            'materiales' => ['*' => [
                'material' => true, 'tarea_nro' => true, 'unidad' => true, 'presupuestado' => true, 'solicitado' => true,
                'saldo' => true, 'excedido' => true, 'porcentaje' => true, 'estado' => true, 'adicional' => true,
            ]],
            'materiales_meta' => ['pedidos_confirmados' => true, 'pedidos_otro_presupuesto' => true, 'sin_historial_formal' => 'lista'],
            'jornales' => ['*' => ['jornal' => true, 'tarea_nro' => true, 'personas' => true, 'dias' => true, 'jornales' => true]],
            'jornales_analitica' => [
                'estado' => true, 'disponible' => true, 'mensaje' => true,
                'periodo' => ['inicio' => true, 'fin' => true, 'fin_informada' => true],
                'obra' => ['id_obra' => true, 'nombre' => true],
                'utilizados' => true,
                'agentes' => ['*' => [
                    'id_usuario' => true, 'nombre' => true, 'utilizados' => true, 'utilizados_menor_al_minimo' => true,
                    'jornadas_imputadas' => true, 'jornadas_indeterminadas' => true,
                    'pendientes_cuantificables' => ['jornadas' => true, 'jornales' => true],
                ]],
                'pendientes' => ['*' => [
                    'motivo' => true, 'jornadas' => true, 'jornales_cuantificables' => true, 'jornadas_indeterminadas' => true,
                    'seguimientos' => 'lista',
                ]],
                'seguimientos_en_conflicto' => 'lista',
                'registros' => ['novedades' => true, 'fichajes' => true],
                'modo' => true,
                'asignacion_manual' => ['disponible' => true, 'agentes_vigentes' => true],
                'titularidad' => [
                    'cedidas' => ['jornadas' => true, 'por_antiguedad' => true, 'por_asignacion_manual' => true, 'seguimientos' => 'lista'],
                    'sin_titular' => ['jornadas' => true],
                    'conflictos' => ['jornadas' => true, 'seguimientos' => 'lista'],
                ],
                'presupuestado' => ['jornales' => true, 'lineas' => true],
                'resumen' => [
                    'presupuestados' => true, 'utilizados' => true, 'saldo' => true, 'excedido' => true,
                    'menor_al_minimo' => ['utilizados' => true, 'saldo' => true, 'excedido' => true],
                    'porcentaje' => true, 'estado_consumo' => true,
                ],
            ],
            'autorizaciones' => ['pendientes' => true, 'autorizadas' => true, 'rechazadas' => true],
        ];
    }
}

if (!function_exists('proyectarDashboardSeguimientoOperativo')) {
    /**
     * Devuelve exclusivamente los campos operativos de la respuesta completa del Panel (lista blanca). Funcion pura.
     * Sin importes, precios unitarios, valores promedio monetarios, moneda, subtotales ni totales monetarios.
     */
    function proyectarDashboardSeguimientoOperativo(array $datos): array
    {
        $incluir = true;
        $proyectado = dashboardSeguimientoProyectarPorEsquema($datos, dashboardSeguimientoEsquemaOperativo(), $incluir);

        return is_array($proyectado) ? $proyectado : [];
    }
}
