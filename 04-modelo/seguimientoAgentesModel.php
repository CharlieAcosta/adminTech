<?php

// Helpers de Seguimiento conservados para la asignacion de obra y el Panel de analitica.

require_once __DIR__ . '/conectDB.php';
require_once __DIR__ . '/schemaIntrospectionModel.php';
require_once __DIR__ . '/ordenCompraWorkflowModel.php';
require_once __DIR__ . '/../10-clases/Auditoria.php';

if (!function_exists('perfilPuedeAdministrarAgentesSeguimiento')) {
    /**
     * Solo Administrador o superior puede administrar la obra. Se usa para mostrar el icono del
     * listado como para autorizar los endpoints.
     */
    function perfilPuedeAdministrarAgentesSeguimiento(?string $perfil): bool
    {
        return in_array(
            normalizarPerfilOrdenCompraSeguimiento($perfil),
            ['Super Administrador', 'Administrador'],
            true
        );
    }
}

if (!function_exists('seguimientoAgentesEjecutarFilas')) {
    // Ejecuta una consulta preparada y devuelve todas las filas asociativas.
    function seguimientoAgentesEjecutarFilas(mysqli $db, string $sql, string $tipos = '', array $params = []): array
    {
        $stmt = mysqli_prepare($db, $sql);
        if (!$stmt) {
            throw new RuntimeException('No se pudo preparar la consulta: ' . mysqli_error($db));
        }

        if ($tipos !== '') {
            mysqli_stmt_bind_param($stmt, $tipos, ...$params);
        }
        if (!mysqli_stmt_execute($stmt)) {
            $mensaje = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);
            throw new RuntimeException('No se pudo ejecutar la consulta: ' . $mensaje);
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

if (!function_exists('seguimientoAgentesNombre')) {
    // "Apellido Nombre", mismo orden de presentacion que el resto de los listados de agentes.
    function seguimientoAgentesNombre(array $fila, int $idUsuario): string
    {
        $nombre = trim(trim((string)($fila['apellidos'] ?? '')) . ' ' . trim((string)($fila['nombres'] ?? '')));

        return $nombre !== '' ? $nombre : 'Agente #' . $idUsuario;
    }
}

if (!function_exists('seguimientoAgentesResultado')) {
    function seguimientoAgentesResultado(bool $ok, int $status, string $msg, ?array $data = null): array
    {
        return ['ok' => $ok, 'status' => $status, 'msg' => $msg, 'data' => $data];
    }
}

if (!function_exists('seguimientoAgentesEstadoSeguimientoEnConexion')) {
    /**
     * Resuelve existencia del Seguimiento y estado de su Orden de Compra con la misma regla que
     * el listado: la OC se evalua solo en seguimientos Ejecutados, sobre el ultimo presupuesto
     * (MAX(id_presupuesto)), con la OC activa y el resolver canonico del workflow de OC.
     * Devuelve null si el seguimiento no existe o esta eliminado.
     */
    function seguimientoAgentesEstadoSeguimientoEnConexion(mysqli $db, int $idPrevisita): ?array
    {
        $previsita = seguimientoAgentesEjecutarFilas(
            $db,
            'SELECT id_previsita, estado_visita FROM previsitas WHERE id_previsita = ? LIMIT 1',
            'i',
            [$idPrevisita]
        )[0] ?? null;

        if (!$previsita || strtoupper(trim((string)($previsita['estado_visita'] ?? ''))) === 'ELIMINADA') {
            return null;
        }

        $estadoOc = 'no_habilitada';
        if (strtoupper(trim((string)($previsita['estado_visita'] ?? ''))) === 'EJECUTADA') {
            $presupuesto = seguimientoAgentesEjecutarFilas(
                $db,
                'SELECT MAX(id_presupuesto) AS id_presupuesto FROM presupuestos WHERE id_previsita = ?',
                'i',
                [$idPrevisita]
            )[0] ?? [];
            $idPresupuesto = (int)($presupuesto['id_presupuesto'] ?? 0);

            if ($idPresupuesto > 0) {
                $ordenCompra = obtenerOrdenCompraActivaPorPresupuestoEnConexion($db, $idPresupuesto);
                $estadoOc = (string)resolverEstadoOrdenCompraCalculado(null, $ordenCompra)['estado'];
            }
        }

        return [
            'id_previsita' => (int)$previsita['id_previsita'],
            'estado_oc' => $estadoOc,
            'oc_cargada' => $estadoOc === 'cargada',
        ];
    }
}

if (!function_exists('seguimientoAgentesAbrirConexion')) {
    function seguimientoAgentesAbrirConexion(): mysqli
    {
        $db = conectDB();
        if (!$db) {
            throw new RuntimeException('No se pudo abrir la conexion.');
        }
        mysqli_set_charset($db, 'utf8mb4');

        return $db;
    }
}
