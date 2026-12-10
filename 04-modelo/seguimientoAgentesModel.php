<?php

// Asignacion de agentes (usuarios) a un Seguimiento, identificado por id_previsita.
// ETAPA 1: solo administra la relacion. No calcula jornales ni toca AEO/Novedades/Obras.
// usuarios y previsitas son MyISAM: no admiten FK, la integridad referencial se valida aqui.
// La tabla seguimiento_agentes la crea la migracion 2026-12-09-A; este modelo nunca la crea.

require_once __DIR__ . '/conectDB.php';
require_once __DIR__ . '/schemaIntrospectionModel.php';
require_once __DIR__ . '/ordenCompraWorkflowModel.php';
require_once __DIR__ . '/../10-clases/Auditoria.php';

if (!function_exists('perfilPuedeAdministrarAgentesSeguimiento')) {
    /**
     * Criterio inicial: solo Administrador o superior. Se usa tanto para mostrar el icono del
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

if (!function_exists('seguimientoAgentesPerfilesNoAsignables')) {
    /**
     * Perfiles (usuarios.perfil) que no se pueden incorporar como agentes de un Seguimiento. Comparacion
     * exacta del nombre: "Tecnico Administrativo" NO esta excluido. No afecta quien puede administrar.
     */
    function seguimientoAgentesPerfilesNoAsignables(): array
    {
        return ['Super Administrador', 'Administrador', 'Administrativo'];
    }
}

if (!function_exists('seguimientoAgentesMotivoNoAsignable')) {
    /**
     * UNICO criterio de elegibilidad para NUEVAS asignaciones (selector y alta). Devuelve null si el usuario
     * es asignable, 'inactivo' si no esta Activo o fue eliminado, o 'perfil' si su perfil esta excluido.
     * Un usuario sin perfil es asignable. No se aplica a las asignaciones que ya existen.
     *
     * @param array $usuario fila de usuarios con estado, log_accion y perfil
     */
    function seguimientoAgentesMotivoNoAsignable(array $usuario): ?string
    {
        if ((string)($usuario['estado'] ?? '') !== 'Activo' || (string)($usuario['log_accion'] ?? '') === 'eliminar') {
            return 'inactivo';
        }
        $perfil = normalizarPerfilOrdenCompraSeguimiento($usuario['perfil'] ?? null);

        return in_array($perfil, seguimientoAgentesPerfilesNoAsignables(), true) ? 'perfil' : null;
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

if (!function_exists('seguimientoAgentesListarEnConexion')) {
    /**
     * Asignados (siempre, aunque el agente se haya desactivado o cambiado de perfil despues) y
     * agentes seleccionables (elegibles segun seguimientoAgentesMotivoNoAsignable, sin los ya asignados).
     * Sin N+1: dos consultas fijas.
     */
    function seguimientoAgentesListarEnConexion(mysqli $db, int $idPrevisita, bool $incluirSeleccionables): array
    {
        $filasAsignados = seguimientoAgentesEjecutarFilas(
            $db,
            "
            SELECT sa.id_usuario, u.apellidos, u.nombres, u.estado
            FROM seguimiento_agentes sa
            LEFT JOIN usuarios u ON u.id_usuario = sa.id_usuario
            WHERE sa.id_previsita = ?
            ORDER BY (u.apellidos IS NULL) ASC, u.apellidos ASC, u.nombres ASC, sa.id_usuario ASC
            ",
            'i',
            [$idPrevisita]
        );

        $asignados = [];
        foreach ($filasAsignados as $fila) {
            $idUsuario = (int)$fila['id_usuario'];
            $asignados[] = [
                'id_usuario' => $idUsuario,
                'nombre' => seguimientoAgentesNombre($fila, $idUsuario),
                'activo' => (string)($fila['estado'] ?? '') === 'Activo',
            ];
        }

        $seleccionables = [];
        if ($incluirSeleccionables) {
            $filasSeleccionables = seguimientoAgentesEjecutarFilas(
                $db,
                "
                SELECT u.id_usuario, u.apellidos, u.nombres, u.estado, u.log_accion, u.perfil
                FROM usuarios u
                WHERE u.estado = 'Activo'
                  AND (u.log_accion IS NULL OR u.log_accion <> 'eliminar')
                  AND NOT EXISTS (
                      SELECT 1
                      FROM seguimiento_agentes sa
                      WHERE sa.id_previsita = ?
                        AND sa.id_usuario = u.id_usuario
                  )
                ORDER BY u.apellidos ASC, u.nombres ASC, u.id_usuario ASC
                ",
                'i',
                [$idPrevisita]
            );

            foreach ($filasSeleccionables as $fila) {
                if (seguimientoAgentesMotivoNoAsignable($fila) !== null) {
                    continue;
                }
                $idUsuario = (int)$fila['id_usuario'];
                $seleccionables[] = [
                    'id_usuario' => $idUsuario,
                    'nombre' => seguimientoAgentesNombre($fila, $idUsuario),
                ];
            }
        }

        return ['asignados' => $asignados, 'seleccionables' => $seleccionables];
    }
}

if (!function_exists('seguimientoAgentesConstruirDatosEnConexion')) {
    function seguimientoAgentesConstruirDatosEnConexion(mysqli $db, int $idPrevisita, bool $ocCargada): array
    {
        $listas = seguimientoAgentesListarEnConexion($db, $idPrevisita, $ocCargada);

        return [
            'id_previsita' => $idPrevisita,
            'oc_cargada' => $ocCargada,
            'asignados' => $listas['asignados'],
            'seleccionables' => $listas['seleccionables'],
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

if (!function_exists('seguimientoAgentesAuditar')) {
    // Auditoria con el mecanismo vigente (clase Auditoria). Best-effort: no revierte la asignacion.
    function seguimientoAgentesAuditar(mysqli $db, string $tipo, array $actor, string $descripcion): void
    {
        try {
            $auditoria = new Auditoria($db);
            $idUsuario = (int)($actor['id_usuario'] ?? 0);
            $email = (string)($actor['email'] ?? '');
            $perfil = (string)($actor['perfil'] ?? '');
            $url = (string)($_SERVER['REQUEST_URI'] ?? '');

            if ($tipo === 'alta') {
                $auditoria->registrarAlta($idUsuario, $email, $perfil, 'SEGUIMIENTO - AGENTES', $url, $descripcion);
            } else {
                $auditoria->registrarBorrado($idUsuario, $email, $perfil, 'SEGUIMIENTO - AGENTES', $url, $descripcion);
            }
        } catch (Throwable $e) {
            error_log('seguimientoAgentesAuditar: ' . $e->getMessage());
        }
    }
}

if (!function_exists('seguimientoAgentesObtener')) {
    /** Consulta (solo lectura): asignados + seleccionables del Seguimiento. */
    function seguimientoAgentesObtener(int $idPrevisita): array
    {
        $db = seguimientoAgentesAbrirConexion();

        try {
            if (!tabla_existe($db, 'seguimiento_agentes')) {
                return seguimientoAgentesResultado(false, 503, 'La asignacion de agentes aun no esta disponible: falta ejecutar la migracion.');
            }

            $seguimiento = seguimientoAgentesEstadoSeguimientoEnConexion($db, $idPrevisita);
            if ($seguimiento === null) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro el seguimiento solicitado.');
            }

            return seguimientoAgentesResultado(
                true,
                200,
                '',
                seguimientoAgentesConstruirDatosEnConexion($db, $idPrevisita, $seguimiento['oc_cargada'])
            );
        } finally {
            mysqli_close($db);
        }
    }
}

if (!function_exists('seguimientoAgentesAsignar')) {
    /** Alta de una asignacion (persistencia inmediata). Revalida OC y agente en el servidor. */
    function seguimientoAgentesAsignar(int $idPrevisita, int $idAgente, array $actor): array
    {
        $db = seguimientoAgentesAbrirConexion();

        try {
            if (!tabla_existe($db, 'seguimiento_agentes')) {
                return seguimientoAgentesResultado(false, 503, 'La asignacion de agentes aun no esta disponible: falta ejecutar la migracion.');
            }

            $seguimiento = seguimientoAgentesEstadoSeguimientoEnConexion($db, $idPrevisita);
            if ($seguimiento === null) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro el seguimiento solicitado.');
            }
            if (!$seguimiento['oc_cargada']) {
                return seguimientoAgentesResultado(false, 409, 'La Orden de compra del seguimiento no esta en estado cargada.');
            }

            $agente = seguimientoAgentesEjecutarFilas(
                $db,
                'SELECT id_usuario, apellidos, nombres, estado, log_accion, perfil FROM usuarios WHERE id_usuario = ? LIMIT 1',
                'i',
                [$idAgente]
            )[0] ?? null;
            if (!$agente) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro el agente seleccionado.');
            }
            // Elegibilidad del CANDIDATO (mismo criterio que el selector). El perfil de quien administra es
            // el de la sesion, ya validado en el controlador.
            $motivo = seguimientoAgentesMotivoNoAsignable($agente);
            if ($motivo === 'inactivo') {
                return seguimientoAgentesResultado(false, 409, 'El agente seleccionado no esta activo.');
            }
            if ($motivo === 'perfil') {
                return seguimientoAgentesResultado(false, 409, 'El perfil del usuario seleccionado no puede asignarse como agente.');
            }

            $idUsuarioAlta = (int)($actor['id_usuario'] ?? 0);
            $idUsuarioAlta = $idUsuarioAlta > 0 ? $idUsuarioAlta : null;

            $stmt = mysqli_prepare(
                $db,
                'INSERT INTO seguimiento_agentes (id_previsita, id_usuario, id_usuario_alta) VALUES (?, ?, ?)'
            );
            if (!$stmt) {
                throw new RuntimeException('No se pudo preparar la asignacion: ' . mysqli_error($db));
            }
            mysqli_stmt_bind_param($stmt, 'iii', $idPrevisita, $idAgente, $idUsuarioAlta);

            $duplicado = false;
            try {
                $insertado = mysqli_stmt_execute($stmt);
                $duplicado = !$insertado && (int)mysqli_stmt_errno($stmt) === 1062;
                $errorInsert = mysqli_stmt_error($stmt);
            } catch (mysqli_sql_exception $e) {
                $insertado = false;
                $duplicado = (int)$e->getCode() === 1062;
                $errorInsert = $e->getMessage();
            }
            mysqli_stmt_close($stmt);

            if ($duplicado) {
                // La UNIQUE (id_previsita, id_usuario) impide la segunda asignacion, incluso concurrente.
                return seguimientoAgentesResultado(false, 409, 'El agente ya esta asignado a este seguimiento.');
            }
            if (!$insertado) {
                throw new RuntimeException('No se pudo registrar la asignacion: ' . $errorInsert);
            }

            seguimientoAgentesAuditar(
                $db,
                'alta',
                $actor,
                'Asigno al agente ' . $idAgente . ' (' . seguimientoAgentesNombre($agente, $idAgente) . ') al seguimiento ' . $idPrevisita
            );

            return seguimientoAgentesResultado(
                true,
                200,
                'Agente asignado.',
                seguimientoAgentesConstruirDatosEnConexion($db, $idPrevisita, true)
            );
        } finally {
            mysqli_close($db);
        }
    }
}

if (!function_exists('seguimientoAgentesQuitar')) {
    /**
     * Baja de UNA asignacion (id_previsita + id_usuario). No toca usuarios ni otras asignaciones.
     * No exige OC cargada: cerrar vinculaciones existentes se permite aunque el Seguimiento la haya perdido
     * (incorporar agentes si la exige, ver seguimientoAgentesAsignar).
     */
    function seguimientoAgentesQuitar(int $idPrevisita, int $idAgente, array $actor): array
    {
        $db = seguimientoAgentesAbrirConexion();

        try {
            if (!tabla_existe($db, 'seguimiento_agentes')) {
                return seguimientoAgentesResultado(false, 503, 'La asignacion de agentes aun no esta disponible: falta ejecutar la migracion.');
            }

            $seguimiento = seguimientoAgentesEstadoSeguimientoEnConexion($db, $idPrevisita);
            if ($seguimiento === null) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro el seguimiento solicitado.');
            }

            $asignacion = seguimientoAgentesEjecutarFilas(
                $db,
                "
                SELECT sa.id_usuario, u.apellidos, u.nombres
                FROM seguimiento_agentes sa
                LEFT JOIN usuarios u ON u.id_usuario = sa.id_usuario
                WHERE sa.id_previsita = ? AND sa.id_usuario = ?
                LIMIT 1
                ",
                'ii',
                [$idPrevisita, $idAgente]
            )[0] ?? null;
            if (!$asignacion) {
                return seguimientoAgentesResultado(false, 404, 'El agente no esta asignado a este seguimiento.');
            }

            $stmt = mysqli_prepare($db, 'DELETE FROM seguimiento_agentes WHERE id_previsita = ? AND id_usuario = ? LIMIT 1');
            if (!$stmt) {
                throw new RuntimeException('No se pudo preparar la baja: ' . mysqli_error($db));
            }
            mysqli_stmt_bind_param($stmt, 'ii', $idPrevisita, $idAgente);
            $eliminado = mysqli_stmt_execute($stmt);
            $filasAfectadas = mysqli_stmt_affected_rows($stmt);
            $errorDelete = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);

            if (!$eliminado) {
                throw new RuntimeException('No se pudo eliminar la asignacion: ' . $errorDelete);
            }
            if ($filasAfectadas < 1) {
                return seguimientoAgentesResultado(false, 404, 'El agente no esta asignado a este seguimiento.');
            }

            seguimientoAgentesAuditar(
                $db,
                'baja',
                $actor,
                'Quito al agente ' . $idAgente . ' (' . seguimientoAgentesNombre($asignacion, $idAgente) . ') del seguimiento ' . $idPrevisita
            );

            return seguimientoAgentesResultado(
                true,
                200,
                'Asignacion eliminada.',
                // Sin OC cargada no se devuelven agentes seleccionables: no se puede incorporar.
                seguimientoAgentesConstruirDatosEnConexion($db, $idPrevisita, $seguimiento['oc_cargada'])
            );
        } finally {
            mysqli_close($db);
        }
    }
}
