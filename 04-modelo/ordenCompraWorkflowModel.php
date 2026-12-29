<?php

require_once __DIR__ . '/schemaIntrospectionModel.php';
require_once __DIR__ . '/ordenCompraModel.php';
require_once __DIR__ . '/presupuestoIntervencionesModel.php';

if (!function_exists('normalizarPerfilOrdenCompraSeguimiento')) {
    function normalizarPerfilOrdenCompraSeguimiento(?string $perfil): string
    {
        return trim((string)$perfil);
    }
}

if (!function_exists('perfilesSeguimientoCompletoOrdenCompra')) {
    function perfilesSeguimientoCompletoOrdenCompra(): array
    {
        return [
            'Super Administrador',
            'Administrador',
            'Técnico',
            'Tecnico',
            'Tecnico Administrativo',
        ];
    }
}

if (!function_exists('perfilesAdministrativosOrdenCompra')) {
    function perfilesAdministrativosOrdenCompra(): array
    {
        return [
            'Super Administrador',
            'Administrador',
            'Administrativo',
        ];
    }
}

if (!function_exists('perfilPuedeVerSeguimientoCompletoOrdenCompra')) {
    function perfilPuedeVerSeguimientoCompletoOrdenCompra(?string $perfil): bool
    {
        return in_array(
            normalizarPerfilOrdenCompraSeguimiento($perfil),
            perfilesSeguimientoCompletoOrdenCompra(),
            true
        );
    }
}

if (!function_exists('perfilPuedeConsultarListadoSeguimiento')) {
    /**
     * Perfiles que acceden al listado de Seguimiento de obra (mismo conjunto que habilita
     * la tarjeta del panel): seguimiento completo + bandeja administrativa de Orden de compra.
     * Cada perfil conserva luego sus restricciones propias dentro de poblarDatableAll().
     */
    function perfilPuedeConsultarListadoSeguimiento(?string $perfil): bool
    {
        return perfilPuedeVerSeguimientoCompletoOrdenCompra($perfil)
            || perfilPuedeAccederSoloOrdenCompra($perfil);
    }
}

if (!function_exists('puedeVerAutorizacionesPendientesPedidoMateriales')) {
    /**
     * Permiso de SOLO CONSULTA: alerta "Aut. pend." del panel y filtro del listado.
     * Es independiente de puedeAutorizarPedidoMateriales(), que gobierna la resolucion
     * (autorizar/rechazar). Coincide con los perfiles que ya gestionan Pedido de materiales.
     */
    function puedeVerAutorizacionesPendientesPedidoMateriales(?string $perfil): bool
    {
        return perfilPuedeVerSeguimientoCompletoOrdenCompra($perfil);
    }
}

if (!function_exists('puedeAutorizarPedidoMateriales')) {
    function puedeAutorizarPedidoMateriales(?string $perfil): bool
    {
        return in_array(
            normalizarPerfilOrdenCompraSeguimiento($perfil),
            ['Super Administrador', 'Administrador'],
            true
        );
    }
}

if (!function_exists('perfilPuedeVerPanelAnaliticaSeguimiento')) {
    /**
     * v2.1: acceso al Panel de analitica de Seguimiento = acceso al modulo (mismo conjunto que el listado). No otorga
     * permisos de escritura ni de importes. Se usa tanto para mostrar el icono del listado como para autorizar el
     * endpoint. El Administrativo solo puede consultar los Seguimientos de su bandeja (ver
     * perfilPuedeConsultarSeguimientoEnPanelAnaliticaEnConexion()).
     */
    function perfilPuedeVerPanelAnaliticaSeguimiento(?string $perfil): bool
    {
        return perfilPuedeConsultarListadoSeguimiento($perfil);
    }
}

if (!function_exists('resolverPerfilEfectivoDesdeUsuarioYSimulacion')) {
    /**
     * v2.1. Perfil efectivo a partir de la FILA ACTUAL del usuario en la base y del estado del simulador de acceso de la
     * sesion (disfrazController). Funcion pura. Usuario inexistente, no Activo o eliminado => null. El perfil simulado solo
     * rige si el perfil REAL es Super Administrador y es uno de los perfiles simulables; en cualquier otro caso rige el real.
     */
    function resolverPerfilEfectivoDesdeUsuarioYSimulacion(?array $usuario, $disfraz): ?string
    {
        if (!$usuario || (string)($usuario['estado'] ?? '') !== 'Activo' || (string)($usuario['log_accion'] ?? '') === 'eliminar') {
            return null;
        }

        $perfilReal = normalizarPerfilOrdenCompraSeguimiento($usuario['perfil'] ?? null);
        if (
            $perfilReal === 'Super Administrador'
            && is_array($disfraz)
            && !empty($disfraz['activo'])
            && in_array((string)($disfraz['perfil_disfraz'] ?? ''), ['Administrador', 'Administrativo', 'Técnico', 'Tecnico Administrativo', 'Operario'], true)
        ) {
            return (string)$disfraz['perfil_disfraz'];
        }

        return $perfilReal;
    }
}

if (!function_exists('perfilPuedeVerImportesPanelAnaliticaSeguimiento')) {
    /**
     * v2.1: unicos perfiles que ven informacion monetaria en el Panel. Permiso independiente: no se reutilizan los de
     * administrar agentes ni autorizar materiales aunque hoy coincidan los perfiles. Perfil desconocido o vacio => false.
     */
    function perfilPuedeVerImportesPanelAnaliticaSeguimiento(?string $perfil): bool
    {
        return in_array(
            normalizarPerfilOrdenCompraSeguimiento($perfil),
            ['Super Administrador', 'Administrador'],
            true
        );
    }
}

if (!function_exists('perfilPuedeAccederSoloOrdenCompra')) {
    function perfilPuedeAccederSoloOrdenCompra(?string $perfil): bool
    {
        return normalizarPerfilOrdenCompraSeguimiento($perfil) === 'Administrativo';
    }
}

if (!function_exists('perfilPuedeEditarOrdenCompra')) {
    function perfilPuedeEditarOrdenCompra(?string $perfil): bool
    {
        return in_array(
            normalizarPerfilOrdenCompraSeguimiento($perfil),
            perfilesAdministrativosOrdenCompra(),
            true
        );
    }
}

if (!function_exists('perfilSoloPuedeVerOrdenCompra')) {
    function perfilSoloPuedeVerOrdenCompra(?string $perfil): bool
    {
        $perfil = normalizarPerfilOrdenCompraSeguimiento($perfil);

        return in_array($perfil, ['Técnico', 'Tecnico', 'Tecnico Administrativo'], true);
    }
}

if (!function_exists('estadoComercialHabilitaOrdenCompra')) {
    function estadoComercialHabilitaOrdenCompra(?string $estadoComercial): bool
    {
        return strtoupper(trim((string)$estadoComercial)) === 'APROBADO';
    }
}

if (!function_exists('normalizarEstadoOrdenCompra')) {
    function normalizarEstadoOrdenCompra(?string $estado): string
    {
        $estado = strtolower(trim((string)$estado));
        $permitidos = ['pendiente', 'cargada', 'observada', 'anulada', 'no_habilitada'];

        return in_array($estado, $permitidos, true) ? $estado : 'no_habilitada';
    }
}

if (!function_exists('normalizarFiltroEstadoOrdenCompraAdministrativo')) {
    function normalizarFiltroEstadoOrdenCompraAdministrativo(?string $filtro): string
    {
        $filtro = strtolower(trim((string)$filtro));
        $filtro = str_replace(['-', ' '], '_', $filtro);
        $permitidos = ['pendientes', 'cargadas', 'todas_oc', 'previsita', 'pendientes_previsita'];

        return in_array($filtro, $permitidos, true) ? $filtro : 'pendientes';
    }
}

if (!function_exists('normalizarFiltroEstadoOrdenCompraSeguimiento')) {
    function normalizarFiltroEstadoOrdenCompraSeguimiento(?string $filtro): string
    {
        $filtro = strtolower(trim((string)$filtro));
        $filtro = str_replace(['-', ' '], '_', $filtro);
        $permitidos = ['pendientes', 'cargadas', 'todas_oc'];

        return in_array($filtro, $permitidos, true) ? $filtro : '';
    }
}

if (!function_exists('estadoOrdenCompraCoincideConFiltroSeguimiento')) {
    function estadoOrdenCompraCoincideConFiltroSeguimiento(array $estadoOrdenCompra, ?string $filtro): bool
    {
        $estado = normalizarEstadoOrdenCompra((string)($estadoOrdenCompra['estado'] ?? 'no_habilitada'));
        $filtro = normalizarFiltroEstadoOrdenCompraSeguimiento($filtro);

        if ($filtro === '') {
            return true;
        }

        if ($filtro === 'pendientes') {
            return $estado === 'pendiente';
        }

        if ($filtro === 'cargadas') {
            return in_array($estado, ['cargada', 'observada'], true);
        }

        return $estado !== 'no_habilitada';
    }
}

if (!function_exists('estadoOrdenCompraCoincideConFiltroAdministrativo')) {
    function estadoOrdenCompraCoincideConFiltroAdministrativo(array $estadoOrdenCompra, ?string $filtro): bool
    {
        $filtro = normalizarFiltroEstadoOrdenCompraAdministrativo($filtro);

        return estadoOrdenCompraCoincideConFiltroSeguimiento($estadoOrdenCompra, $filtro);
    }
}

if (!function_exists('etiquetaEstadoOrdenCompra')) {
    function etiquetaEstadoOrdenCompra(string $estado): string
    {
        $map = [
            'no_habilitada' => 'No habilitada',
            'pendiente' => 'Pendiente',
            'cargada' => 'Cargada',
            'observada' => 'Observada',
            'anulada' => 'Anulada',
        ];

        return $map[normalizarEstadoOrdenCompra($estado)] ?? 'No habilitada';
    }
}

if (!function_exists('badgeClassEstadoOrdenCompra')) {
    function badgeClassEstadoOrdenCompra(string $estado): string
    {
        $map = [
            'no_habilitada' => 'badge-secondary',
            'pendiente' => 'badge-warning',
            'cargada' => 'badge-success',
            'observada' => 'badge-danger',
            'anulada' => 'badge-dark',
        ];

        return $map[normalizarEstadoOrdenCompra($estado)] ?? 'badge-secondary';
    }
}

if (!function_exists('resolverEstadoOrdenCompraCalculado')) {
    function resolverEstadoOrdenCompraCalculado(?string $estadoComercialPresupuesto, ?array $ordenCompra = null): array
    {
        $numeroOc = trim((string)($ordenCompra['numero_oc'] ?? ''));
        $tieneOrdenCompra = is_array($ordenCompra) && !empty($ordenCompra);

        if ($tieneOrdenCompra) {
            $estado = function_exists('normalizarEstadoOrdenCompraPersistida')
                ? normalizarEstadoOrdenCompraPersistida((string)($ordenCompra['estado'] ?? 'cargada'))
                : normalizarEstadoOrdenCompra((string)($ordenCompra['estado'] ?? 'cargada'));
        } elseif (estadoComercialHabilitaOrdenCompra($estadoComercialPresupuesto)) {
            $estado = 'pendiente';
        } else {
            $estado = 'no_habilitada';
        }

        return [
            'estado' => $estado,
            'estado_label' => etiquetaEstadoOrdenCompra($estado),
            'badge_class' => badgeClassEstadoOrdenCompra($estado),
            'numero_oc' => $numeroOc,
            'tiene_oc' => $tieneOrdenCompra,
            'habilitada' => $estado !== 'no_habilitada',
            'puede_cargar' => $estado === 'pendiente',
        ];
    }
}

if (!function_exists('resolverEstadoOrdenCompraPorPresupuestoEnConexion')) {
    function resolverEstadoOrdenCompraPorPresupuestoEnConexion(
        mysqli $db,
        int $idPresupuesto,
        ?string $estadoComercialPresupuesto
    ): array {
        $ordenCompra = obtenerOrdenCompraActivaPorPresupuestoEnConexion($db, $idPresupuesto);

        return resolverEstadoOrdenCompraCalculado($estadoComercialPresupuesto, $ordenCompra);
    }
}

if (!function_exists('perfilPuedeAccederSeguimientoOrdenCompra')) {
    function perfilPuedeAccederSeguimientoOrdenCompra(?string $perfil, array $estadoOrdenCompra): bool
    {
        if (perfilPuedeVerSeguimientoCompletoOrdenCompra($perfil)) {
            return true;
        }

        return perfilPuedeAccederSoloOrdenCompra($perfil) && !empty($estadoOrdenCompra['habilitada']);
    }
}

if (!function_exists('seguimientoEstaEnBandejaAdministrativa')) {
    /**
     * v2.1. Elegibilidad de un Seguimiento NO eliminado para la bandeja del Administrativo: la misma que aplica
     * poblarDatableAll() fila por fila (presupuestosController.php). Es consultable si la previsita es administrativa
     * (Programada, Reprogramada o Vencida) o si esta Ejecutada y su OC esta habilitada ('habilitada' de
     * resolverEstadoOrdenCompraCalculado). Los filtros de tiempo, busqueda y estado del listado no son autorizacion.
     * Funcion pura.
     */
    function seguimientoEstaEnBandejaAdministrativa(?string $estadoVisita, array $estadoOrdenCompra): bool
    {
        $estado = strtoupper(trim((string)$estadoVisita));
        if (in_array($estado, ['PROGRAMADA', 'REPROGRAMADA', 'VENCIDA'], true)) {
            return true;
        }

        return $estado === 'EJECUTADA' && !empty($estadoOrdenCompra['habilitada']);
    }
}

if (!function_exists('perfilPuedeConsultarSeguimientoEnPanelAnaliticaEnConexion')) {
    /**
     * v2.1. Autorizacion del Panel para UN Seguimiento. Los perfiles de seguimiento completo ven todos los registros
     * del listado (no hay filtro por usuario), igual que aqui. El Administrativo solo los de su bandeja: se reproduce el
     * estado de OC del listado (ultimo presupuesto, estado comercial activo segun el modo del circuito y OC activa
     * cargada/observada mas reciente). Seguimiento inexistente, eliminado, no elegible o cualquier error => false
     * (denegacion segura; el llamador responde como un Seguimiento inexistente para no revelar su existencia).
     */
    function perfilPuedeConsultarSeguimientoEnPanelAnaliticaEnConexion(mysqli $db, ?string $perfil, int $idPrevisita): bool
    {
        if ($idPrevisita <= 0 || !perfilPuedeVerPanelAnaliticaSeguimiento($perfil)) {
            return false;
        }
        if (!perfilPuedeAccederSoloOrdenCompra($perfil)) {
            return true;
        }

        try {
            $stmt = mysqli_prepare($db, 'SELECT estado_visita FROM previsitas WHERE id_previsita = ? LIMIT 1');
            if (!$stmt) {
                return false;
            }
            mysqli_stmt_bind_param($stmt, 'i', $idPrevisita);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $previsita = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($stmt);
            if (!$previsita) {
                return false;
            }

            $estadoOrdenCompra = resolverEstadoOrdenCompraCalculado(null);
            if (strtoupper(trim((string)($previsita['estado_visita'] ?? ''))) === 'EJECUTADA') {
                if (!function_exists('obtenerModoActivoCircuitoComercialPresupuestos')) {
                    return false;
                }
                $modo = normalizarModoEnvioMailPresupuestos(obtenerModoActivoCircuitoComercialPresupuestos());
                $columnaComercial = columnaEstadoComercialPresupuestoPorModo($modo);
                if (!preg_match('/^[a-z_]{1,64}$/', $columnaComercial)) {
                    return false;
                }
                $tieneColumna = columna_existe($db, 'presupuestos', $columnaComercial);

                $stmt = mysqli_prepare(
                    $db,
                    'SELECT id_presupuesto, ' . ($tieneColumna ? "`{$columnaComercial}`" : "'' ") . ' AS estado_comercial_columna
                     FROM presupuestos WHERE id_previsita = ? ORDER BY id_presupuesto DESC LIMIT 1'
                );
                if (!$stmt) {
                    return false;
                }
                mysqli_stmt_bind_param($stmt, 'i', $idPrevisita);
                mysqli_stmt_execute($stmt);
                $res = mysqli_stmt_get_result($stmt);
                $presupuesto = $res ? mysqli_fetch_assoc($res) : null;
                mysqli_stmt_close($stmt);

                $estadoComercial = '';
                $ordenCompraActiva = null;
                if ($presupuesto) {
                    $idPresupuesto = (int)$presupuesto['id_presupuesto'];
                    $datos = [$columnaComercial => (string)($presupuesto['estado_comercial_columna'] ?? '')];
                    if (tabla_existe($db, 'presupuesto_historial_comercial')) {
                        $stmt = mysqli_prepare(
                            $db,
                            'SELECT estado_resultante FROM presupuesto_historial_comercial
                             WHERE id_presupuesto = ? AND modo_circuito = ? ORDER BY id_historial_comercial DESC LIMIT 1'
                        );
                        if (!$stmt) {
                            return false;
                        }
                        mysqli_stmt_bind_param($stmt, 'is', $idPresupuesto, $modo);
                        mysqli_stmt_execute($stmt);
                        $res = mysqli_stmt_get_result($stmt);
                        $historial = $res ? mysqli_fetch_assoc($res) : null;
                        mysqli_stmt_close($stmt);
                        $datos[$modo === 'smtp' ? 'ultimo_estado_historial_comercial_smtp' : 'ultimo_estado_historial_comercial_simulacion']
                            = (string)($historial['estado_resultante'] ?? '');
                    }
                    $estadoComercial = obtenerEstadoComercialActivoDesdePresupuesto($datos, $modo);
                    $ordenCompraActiva = obtenerOrdenCompraActivaPorPresupuestoEnConexion($db, $idPresupuesto);
                }
                $estadoOrdenCompra = resolverEstadoOrdenCompraCalculado($estadoComercial, $ordenCompraActiva);
            }

            return seguimientoEstaEnBandejaAdministrativa((string)$previsita['estado_visita'], $estadoOrdenCompra);
        } catch (Throwable $e) {
            error_log('perfilPuedeConsultarSeguimientoEnPanelAnaliticaEnConexion: ' . $e->getMessage());

            return false;
        }
    }
}

if (!function_exists('contarOrdenesCompraPendientesEnConexion')) {
    function contarOrdenesCompraPendientesEnConexion(mysqli $db, ?string $modoCircuito = null): int
    {
        if (!tabla_existe($db, 'presupuestos') || !tabla_existe($db, 'previsitas')) {
            return 0;
        }

        $modoCircuito = normalizarModoEnvioMailPresupuestos(
            $modoCircuito ?: obtenerModoActivoCircuitoComercialPresupuestos()
        );
        $columnaEstadoComercial = columnaEstadoComercialPresupuestoPorModo($modoCircuito);
        $tieneColumnaEstadoComercial = columna_existe($db, 'presupuestos', $columnaEstadoComercial);
        $tieneHistorialComercial = tabla_existe($db, 'presupuesto_historial_comercial');

        if (!$tieneColumnaEstadoComercial && !$tieneHistorialComercial) {
            return 0;
        }

        $estadoComercialSql = $tieneColumnaEstadoComercial
            ? "COALESCE(NULLIF(UPPER(TRIM(p.{$columnaEstadoComercial})), ''), UPPER(TRIM(hc.estado_resultante)))"
            : "UPPER(TRIM(hc.estado_resultante))";

        $modoEscapado = mysqli_real_escape_string($db, $modoCircuito);
        $joinHistorial = $tieneHistorialComercial
            ? "
                LEFT JOIN (
                    SELECT h1.id_presupuesto, h1.estado_resultante
                    FROM presupuesto_historial_comercial h1
                    INNER JOIN (
                        SELECT id_presupuesto, MAX(id_historial_comercial) AS id_historial_comercial
                        FROM presupuesto_historial_comercial
                        WHERE modo_circuito = '{$modoEscapado}'
                        GROUP BY id_presupuesto
                    ) uh ON uh.id_historial_comercial = h1.id_historial_comercial
                ) hc ON hc.id_presupuesto = p.id_presupuesto
            "
            : "LEFT JOIN (SELECT NULL AS id_presupuesto, NULL AS estado_resultante) hc ON 1 = 0";

        $joinOrdenCompra = '';
        $whereSinOrdenCompraActiva = '';
        if (
            tablaOrdenesCompraExiste($db)
            && columna_existe($db, 'ordenes_compra', 'id_presupuesto')
            && columna_existe($db, 'ordenes_compra', 'estado')
        ) {
            $joinOrdenCompra = "
                LEFT JOIN ordenes_compra oc
                    ON oc.id_presupuesto = p.id_presupuesto
                   AND COALESCE(LOWER(TRIM(oc.estado)), '') IN ('cargada', 'observada')
            ";
            $whereSinOrdenCompraActiva = "AND oc.id_presupuesto IS NULL";
        }

        $sql = "
            SELECT COUNT(*) AS total
            FROM presupuestos p
            INNER JOIN (
                SELECT id_previsita, MAX(id_presupuesto) AS id_presupuesto
                FROM presupuestos
                GROUP BY id_previsita
            ) up ON up.id_presupuesto = p.id_presupuesto
            INNER JOIN previsitas v ON v.id_previsita = p.id_previsita
            {$joinHistorial}
            {$joinOrdenCompra}
            WHERE {$estadoComercialSql} = 'APROBADO'
              AND v.estado_visita <> 'Eliminada'
              {$whereSinOrdenCompraActiva}
        ";

        $resultado = mysqli_query($db, $sql);
        if (!$resultado) {
            return 0;
        }

        $row = mysqli_fetch_assoc($resultado);
        mysqli_free_result($resultado);

        return (int)($row['total'] ?? 0);
    }
}

if (!function_exists('contarOrdenesCompraPendientes')) {
    function contarOrdenesCompraPendientes(?string $modoCircuito = null): int
    {
        $db = conectDB();
        if (!$db) {
            return 0;
        }

        mysqli_set_charset($db, 'utf8mb4');
        $total = contarOrdenesCompraPendientesEnConexion($db, $modoCircuito);
        mysqli_close($db);

        return $total;
    }
}

if (!function_exists('contarOrdenesCompraHabilitadasBandejaAdministrativaEnConexion')) {
    function contarOrdenesCompraHabilitadasBandejaAdministrativaEnConexion(mysqli $db, ?string $modoCircuito = null): int
    {
        if (!tabla_existe($db, 'presupuestos') || !tabla_existe($db, 'previsitas')) {
            return 0;
        }

        $modoCircuito = normalizarModoEnvioMailPresupuestos(
            $modoCircuito ?: obtenerModoActivoCircuitoComercialPresupuestos()
        );
        $columnaEstadoComercial = columnaEstadoComercialPresupuestoPorModo($modoCircuito);
        $tieneColumnaEstadoComercial = columna_existe($db, 'presupuestos', $columnaEstadoComercial);
        $tieneHistorialComercial = tabla_existe($db, 'presupuesto_historial_comercial');

        if (!$tieneColumnaEstadoComercial && !$tieneHistorialComercial) {
            return 0;
        }

        $estadoComercialSql = $tieneColumnaEstadoComercial
            ? "COALESCE(NULLIF(UPPER(TRIM(p.{$columnaEstadoComercial})), ''), UPPER(TRIM(hc.estado_resultante)))"
            : "UPPER(TRIM(hc.estado_resultante))";

        $modoEscapado = mysqli_real_escape_string($db, $modoCircuito);
        $joinHistorial = $tieneHistorialComercial
            ? "
                LEFT JOIN (
                    SELECT h1.id_presupuesto, h1.estado_resultante
                    FROM presupuesto_historial_comercial h1
                    INNER JOIN (
                        SELECT id_presupuesto, MAX(id_historial_comercial) AS id_historial_comercial
                        FROM presupuesto_historial_comercial
                        WHERE modo_circuito = '{$modoEscapado}'
                        GROUP BY id_presupuesto
                    ) uh ON uh.id_historial_comercial = h1.id_historial_comercial
                ) hc ON hc.id_presupuesto = p.id_presupuesto
            "
            : "LEFT JOIN (SELECT NULL AS id_presupuesto, NULL AS estado_resultante) hc ON 1 = 0";

        $sql = "
            SELECT COUNT(*) AS total
            FROM presupuestos p
            INNER JOIN (
                SELECT id_previsita, MAX(id_presupuesto) AS id_presupuesto
                FROM presupuestos
                GROUP BY id_previsita
            ) up ON up.id_presupuesto = p.id_presupuesto
            INNER JOIN previsitas v ON v.id_previsita = p.id_previsita
            {$joinHistorial}
            WHERE {$estadoComercialSql} = 'APROBADO'
              AND v.estado_visita <> 'Eliminada'
        ";

        $resultado = mysqli_query($db, $sql);
        if (!$resultado) {
            return 0;
        }

        $row = mysqli_fetch_assoc($resultado);
        mysqli_free_result($resultado);

        return (int)($row['total'] ?? 0);
    }
}

if (!function_exists('contarOrdenesCompraHabilitadasBandejaAdministrativa')) {
    function contarOrdenesCompraHabilitadasBandejaAdministrativa(?string $modoCircuito = null): int
    {
        $db = conectDB();
        if (!$db) {
            return 0;
        }

        mysqli_set_charset($db, 'utf8mb4');
        $total = contarOrdenesCompraHabilitadasBandejaAdministrativaEnConexion($db, $modoCircuito);
        mysqli_close($db);

        return $total;
    }
}

if (!function_exists('resolverRangoTiempoDesdeAntiguedadOrdenCompra')) {
    function resolverRangoTiempoDesdeAntiguedadOrdenCompra(?int $dias): string
    {
        if ($dias === null || $dias <= 15) {
            return '15_dias';
        }

        if ($dias <= 30) {
            return '30_dias';
        }

        if ($dias <= 90) {
            return 'trimestre';
        }

        if ($dias <= 180) {
            return 'semestre';
        }

        if ($dias <= 365) {
            return 'anio';
        }

        return '';
    }
}

if (!function_exists('resolverRangoInicialOrdenCompraPendienteEnConexion')) {
    function resolverRangoInicialOrdenCompraPendienteEnConexion(mysqli $db, ?string $modoCircuito = null): string
    {
        if (!tabla_existe($db, 'presupuestos') || !tabla_existe($db, 'previsitas')) {
            return '30_dias';
        }

        $modoCircuito = normalizarModoEnvioMailPresupuestos(
            $modoCircuito ?: obtenerModoActivoCircuitoComercialPresupuestos()
        );
        $columnaEstadoComercial = columnaEstadoComercialPresupuestoPorModo($modoCircuito);
        $tieneColumnaEstadoComercial = columna_existe($db, 'presupuestos', $columnaEstadoComercial);
        $tieneHistorialComercial = tabla_existe($db, 'presupuesto_historial_comercial');
        $tieneCreatedAtHistorial = $tieneHistorialComercial
            && columna_existe($db, 'presupuesto_historial_comercial', 'created_at');

        if (!$tieneColumnaEstadoComercial && !$tieneHistorialComercial) {
            return '30_dias';
        }

        $estadoComercialSql = $tieneColumnaEstadoComercial
            ? "COALESCE(NULLIF(UPPER(TRIM(p.{$columnaEstadoComercial})), ''), UPPER(TRIM(hc.estado_resultante)))"
            : "UPPER(TRIM(hc.estado_resultante))";

        $fechaHistorialSelect = $tieneCreatedAtHistorial
            ? 'h1.created_at AS fecha_estado'
            : 'NULL AS fecha_estado';
        $fechaReferenciaSql = $tieneCreatedAtHistorial
            ? "CASE WHEN UPPER(TRIM(hc.estado_resultante)) = 'APROBADO' THEN hc.fecha_estado ELSE v.log_alta END"
            : 'v.log_alta';

        $modoEscapado = mysqli_real_escape_string($db, $modoCircuito);
        $joinHistorial = $tieneHistorialComercial
            ? "
                LEFT JOIN (
                    SELECT h1.id_presupuesto, h1.estado_resultante, {$fechaHistorialSelect}
                    FROM presupuesto_historial_comercial h1
                    INNER JOIN (
                        SELECT id_presupuesto, MAX(id_historial_comercial) AS id_historial_comercial
                        FROM presupuesto_historial_comercial
                        WHERE modo_circuito = '{$modoEscapado}'
                        GROUP BY id_presupuesto
                    ) uh ON uh.id_historial_comercial = h1.id_historial_comercial
                ) hc ON hc.id_presupuesto = p.id_presupuesto
            "
            : "LEFT JOIN (SELECT NULL AS id_presupuesto, NULL AS estado_resultante, NULL AS fecha_estado) hc ON 1 = 0";

        $joinOrdenCompra = '';
        $whereSinOrdenCompraActiva = '';
        if (
            tablaOrdenesCompraExiste($db)
            && columna_existe($db, 'ordenes_compra', 'id_presupuesto')
            && columna_existe($db, 'ordenes_compra', 'estado')
        ) {
            $joinOrdenCompra = "
                LEFT JOIN ordenes_compra oc
                    ON oc.id_presupuesto = p.id_presupuesto
                   AND COALESCE(LOWER(TRIM(oc.estado)), '') IN ('cargada', 'observada')
            ";
            $whereSinOrdenCompraActiva = "AND oc.id_presupuesto IS NULL";
        }

        $sql = "
            SELECT MAX(DATEDIFF(CURDATE(), DATE(COALESCE({$fechaReferenciaSql}, v.log_alta)))) AS max_dias
            FROM presupuestos p
            INNER JOIN (
                SELECT id_previsita, MAX(id_presupuesto) AS id_presupuesto
                FROM presupuestos
                GROUP BY id_previsita
            ) up ON up.id_presupuesto = p.id_presupuesto
            INNER JOIN previsitas v ON v.id_previsita = p.id_previsita
            {$joinHistorial}
            {$joinOrdenCompra}
            WHERE {$estadoComercialSql} = 'APROBADO'
              AND v.estado_visita <> 'Eliminada'
              {$whereSinOrdenCompraActiva}
        ";

        $resultado = mysqli_query($db, $sql);
        if (!$resultado) {
            return '30_dias';
        }

        $row = mysqli_fetch_assoc($resultado);
        mysqli_free_result($resultado);
        $maxDias = isset($row['max_dias']) && $row['max_dias'] !== null
            ? max(0, (int)$row['max_dias'])
            : null;

        return $maxDias === null ? '30_dias' : resolverRangoTiempoDesdeAntiguedadOrdenCompra($maxDias);
    }
}

if (!function_exists('resolverRangoInicialOrdenCompraPendiente')) {
    function resolverRangoInicialOrdenCompraPendiente(?string $modoCircuito = null): string
    {
        $db = conectDB();
        if (!$db) {
            return '30_dias';
        }

        mysqli_set_charset($db, 'utf8mb4');
        $rango = resolverRangoInicialOrdenCompraPendienteEnConexion($db, $modoCircuito);
        mysqli_close($db);

        return $rango;
    }
}
