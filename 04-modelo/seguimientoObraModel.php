<?php

// Asignacion de UNA obra (modulo Obras) a un Seguimiento, identificado por id_previsita.
// ETAPA 2: solo administra la relacion. No calcula jornales ni modifica Obras/AEO/Novedades.
// La cardinalidad maxima (una obra por Seguimiento) la garantiza UNIQUE(id_previsita) en la tabla;
// la validez de los identificadores se controla aqui (previsitas es MyISAM: sin FK).
// La tabla seguimiento_obras la crea la migracion 2026-12-09-B; este modelo nunca la crea.
// Reutiliza los helpers de la Etapa 1 (conexion, filas, resultado y estado de OC del Seguimiento).

require_once __DIR__ . '/seguimientoAgentesModel.php';

if (!function_exists('seguimientoObraNombre')) {
    function seguimientoObraNombre(array $fila, int $idObra): string
    {
        $nombre = trim((string)($fila['obra_nombre'] ?? ''));

        return $nombre !== '' ? $nombre : 'Obra #' . $idObra;
    }
}

if (!function_exists('seguimientoObraDisponible')) {
    /**
     * Misma condicion de disponibilidad que el selector de obras de AEO (aeo_listado.php):
     * obra_estado = 'En curso' y no eliminada (obra_log_accion <> 'delete').
     */
    function seguimientoObraDisponible(array $obra): bool
    {
        return (string)($obra['obra_estado'] ?? '') === 'En curso'
            && (string)($obra['obra_log_accion'] ?? '') !== 'delete';
    }
}

if (!function_exists('seguimientoObraListarEnConexion')) {
    /**
     * Obra asignada (siempre, aunque despues cambie de estado o se elimine en el modulo Obras) y,
     * si no hay obra asignada, las obras seleccionables. Dos consultas fijas, sin N+1.
     */
    function seguimientoObraListarEnConexion(mysqli $db, int $idPrevisita, bool $incluirSeleccionables): array
    {
        $fila = seguimientoAgentesEjecutarFilas(
            $db,
            "
            SELECT so.id_obra, o.obra_nombre, o.obra_estado, o.obra_log_accion
            FROM seguimiento_obras so
            LEFT JOIN obras o ON o.obra_id = so.id_obra
            WHERE so.id_previsita = ?
            LIMIT 1
            ",
            'i',
            [$idPrevisita]
        )[0] ?? null;

        $obra = null;
        if ($fila) {
            $idObra = (int)$fila['id_obra'];
            $obra = [
                'id_obra' => $idObra,
                'nombre' => seguimientoObraNombre($fila, $idObra),
                'estado' => (string)($fila['obra_estado'] ?? ''),
                'eliminada' => (string)($fila['obra_log_accion'] ?? '') === 'delete',
                'disponible' => $fila['obra_estado'] !== null && seguimientoObraDisponible($fila),
            ];
        }

        $seleccionables = [];
        if ($incluirSeleccionables && $obra === null) {
            $filas = seguimientoAgentesEjecutarFilas(
                $db,
                "
                SELECT o.obra_id, o.obra_nombre
                FROM obras o
                WHERE o.obra_estado = 'En curso'
                  AND (o.obra_log_accion IS NULL OR o.obra_log_accion <> 'delete')
                ORDER BY o.obra_nombre ASC, o.obra_id ASC
                "
            );

            // Hay obras con el mismo nombre: se desambigua con el ID solo en esos casos.
            $repeticiones = [];
            foreach ($filas as $f) {
                $clave = mb_strtolower(trim((string)$f['obra_nombre']));
                $repeticiones[$clave] = ($repeticiones[$clave] ?? 0) + 1;
            }
            foreach ($filas as $f) {
                $idObra = (int)$f['obra_id'];
                $nombre = seguimientoObraNombre($f, $idObra);
                if (($repeticiones[mb_strtolower(trim((string)$f['obra_nombre']))] ?? 0) > 1) {
                    $nombre .= ' (#' . $idObra . ')';
                }
                $seleccionables[] = ['id_obra' => $idObra, 'nombre' => $nombre];
            }
        }

        return ['obra' => $obra, 'seleccionables' => $seleccionables];
    }
}

if (!function_exists('seguimientoObraConstruirDatosEnConexion')) {
    function seguimientoObraConstruirDatosEnConexion(mysqli $db, int $idPrevisita, bool $ocCargada): array
    {
        $datos = seguimientoObraListarEnConexion($db, $idPrevisita, $ocCargada);

        return [
            'id_previsita' => $idPrevisita,
            'oc_cargada' => $ocCargada,
            'obra' => $datos['obra'],
            'seleccionables' => $datos['seleccionables'],
        ];
    }
}

if (!function_exists('seguimientoObraAuditar')) {
    // Auditoria con el mecanismo vigente (clase Auditoria). Best-effort: no revierte la asignacion.
    function seguimientoObraAuditar(mysqli $db, string $tipo, array $actor, string $descripcion): void
    {
        try {
            $auditoria = new Auditoria($db);
            $idUsuario = (int)($actor['id_usuario'] ?? 0);
            $email = (string)($actor['email'] ?? '');
            $perfil = (string)($actor['perfil'] ?? '');
            $url = (string)($_SERVER['REQUEST_URI'] ?? '');

            if ($tipo === 'alta') {
                $auditoria->registrarAlta($idUsuario, $email, $perfil, 'SEGUIMIENTO - OBRA', $url, $descripcion);
            } else {
                $auditoria->registrarBorrado($idUsuario, $email, $perfil, 'SEGUIMIENTO - OBRA', $url, $descripcion);
            }
        } catch (Throwable $e) {
            error_log('seguimientoObraAuditar: ' . $e->getMessage());
        }
    }
}

if (!function_exists('seguimientoObraObtener')) {
    /** Consulta (solo lectura): obra asignada + obras seleccionables del Seguimiento. */
    function seguimientoObraObtener(int $idPrevisita): array
    {
        $db = seguimientoAgentesAbrirConexion();

        try {
            if (!tabla_existe($db, 'seguimiento_obras')) {
                return seguimientoAgentesResultado(false, 503, 'La asignacion de obra aun no esta disponible: falta ejecutar la migracion.');
            }

            $seguimiento = seguimientoAgentesEstadoSeguimientoEnConexion($db, $idPrevisita);
            if ($seguimiento === null) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro el seguimiento solicitado.');
            }

            return seguimientoAgentesResultado(
                true,
                200,
                '',
                seguimientoObraConstruirDatosEnConexion($db, $idPrevisita, $seguimiento['oc_cargada'])
            );
        } finally {
            mysqli_close($db);
        }
    }
}

if (!function_exists('seguimientoObraAsignar')) {
    /** Alta de la obra del Seguimiento (persistencia inmediata). Revalida OC, obra y cardinalidad. */
    function seguimientoObraAsignar(int $idPrevisita, int $idObra, array $actor): array
    {
        $db = seguimientoAgentesAbrirConexion();

        try {
            if (!tabla_existe($db, 'seguimiento_obras')) {
                return seguimientoAgentesResultado(false, 503, 'La asignacion de obra aun no esta disponible: falta ejecutar la migracion.');
            }

            $seguimiento = seguimientoAgentesEstadoSeguimientoEnConexion($db, $idPrevisita);
            if ($seguimiento === null) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro el seguimiento solicitado.');
            }
            if (!$seguimiento['oc_cargada']) {
                return seguimientoAgentesResultado(false, 409, 'La Orden de compra del seguimiento no esta en estado cargada.');
            }

            $obra = seguimientoAgentesEjecutarFilas(
                $db,
                'SELECT obra_id, obra_nombre, obra_estado, obra_log_accion FROM obras WHERE obra_id = ? LIMIT 1',
                'i',
                [$idObra]
            )[0] ?? null;
            if (!$obra) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro la obra seleccionada.');
            }
            if (!seguimientoObraDisponible($obra)) {
                return seguimientoAgentesResultado(false, 409, 'La obra seleccionada no esta disponible.');
            }

            $existente = seguimientoAgentesEjecutarFilas(
                $db,
                'SELECT id_obra FROM seguimiento_obras WHERE id_previsita = ? LIMIT 1',
                'i',
                [$idPrevisita]
            )[0] ?? null;
            if ($existente) {
                return seguimientoAgentesResultado(false, 409, 'El seguimiento ya tiene una obra asignada.');
            }

            $idUsuarioAlta = (int)($actor['id_usuario'] ?? 0);
            $idUsuarioAlta = $idUsuarioAlta > 0 ? $idUsuarioAlta : null;

            $stmt = mysqli_prepare(
                $db,
                'INSERT INTO seguimiento_obras (id_previsita, id_obra, id_usuario_alta) VALUES (?, ?, ?)'
            );
            if (!$stmt) {
                throw new RuntimeException('No se pudo preparar la asignacion: ' . mysqli_error($db));
            }
            mysqli_stmt_bind_param($stmt, 'iii', $idPrevisita, $idObra, $idUsuarioAlta);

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
                // La UNIQUE (id_previsita) garantiza una sola obra por Seguimiento, incluso con solicitudes concurrentes.
                return seguimientoAgentesResultado(false, 409, 'El seguimiento ya tiene una obra asignada.');
            }
            if (!$insertado) {
                throw new RuntimeException('No se pudo registrar la asignacion: ' . $errorInsert);
            }

            seguimientoObraAuditar(
                $db,
                'alta',
                $actor,
                'Asigno la obra ' . $idObra . ' (' . seguimientoObraNombre($obra, $idObra) . ') al seguimiento ' . $idPrevisita
            );

            return seguimientoAgentesResultado(
                true,
                200,
                'Obra asignada.',
                seguimientoObraConstruirDatosEnConexion($db, $idPrevisita, true)
            );
        } finally {
            mysqli_close($db);
        }
    }
}

if (!function_exists('seguimientoObraQuitar')) {
    /** Baja de la vinculacion (id_previsita + id_obra). No toca el registro de la obra. */
    function seguimientoObraQuitar(int $idPrevisita, int $idObra, array $actor): array
    {
        $db = seguimientoAgentesAbrirConexion();

        try {
            if (!tabla_existe($db, 'seguimiento_obras')) {
                return seguimientoAgentesResultado(false, 503, 'La asignacion de obra aun no esta disponible: falta ejecutar la migracion.');
            }

            $seguimiento = seguimientoAgentesEstadoSeguimientoEnConexion($db, $idPrevisita);
            if ($seguimiento === null) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro el seguimiento solicitado.');
            }
            if (!$seguimiento['oc_cargada']) {
                return seguimientoAgentesResultado(false, 409, 'La Orden de compra del seguimiento no esta en estado cargada.');
            }

            $asignacion = seguimientoAgentesEjecutarFilas(
                $db,
                "
                SELECT so.id_obra, o.obra_nombre
                FROM seguimiento_obras so
                LEFT JOIN obras o ON o.obra_id = so.id_obra
                WHERE so.id_previsita = ? AND so.id_obra = ?
                LIMIT 1
                ",
                'ii',
                [$idPrevisita, $idObra]
            )[0] ?? null;
            if (!$asignacion) {
                return seguimientoAgentesResultado(false, 404, 'La obra no esta asignada a este seguimiento.');
            }

            $stmt = mysqli_prepare($db, 'DELETE FROM seguimiento_obras WHERE id_previsita = ? AND id_obra = ? LIMIT 1');
            if (!$stmt) {
                throw new RuntimeException('No se pudo preparar la baja: ' . mysqli_error($db));
            }
            mysqli_stmt_bind_param($stmt, 'ii', $idPrevisita, $idObra);
            $eliminado = mysqli_stmt_execute($stmt);
            $filasAfectadas = mysqli_stmt_affected_rows($stmt);
            $errorDelete = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);

            if (!$eliminado) {
                throw new RuntimeException('No se pudo eliminar la asignacion: ' . $errorDelete);
            }
            if ($filasAfectadas < 1) {
                return seguimientoAgentesResultado(false, 404, 'La obra no esta asignada a este seguimiento.');
            }

            seguimientoObraAuditar(
                $db,
                'baja',
                $actor,
                'Quito la obra ' . $idObra . ' (' . seguimientoObraNombre($asignacion, $idObra) . ') del seguimiento ' . $idPrevisita
            );

            return seguimientoAgentesResultado(
                true,
                200,
                'Asignacion eliminada.',
                seguimientoObraConstruirDatosEnConexion($db, $idPrevisita, true)
            );
        } finally {
            mysqli_close($db);
        }
    }
}

if (!function_exists('seguimientoAsignacionesIndicadores')) {
    /**
     * Indicadores para colorear los iconos del listado (verde = hay asignacion persistida).
     * Dos consultas agrupadas por render, nunca por fila. Si aun no existe alguna tabla
     * (migracion pendiente) o falla la consulta, ese indicador queda vacio: no rompe el listado.
     */
    function seguimientoAsignacionesIndicadores(): array
    {
        $indicadores = ['agentes' => [], 'obras' => []];

        try {
            $db = seguimientoAgentesAbrirConexion();
        } catch (Throwable $e) {
            error_log('seguimientoAsignacionesIndicadores: ' . $e->getMessage());

            return $indicadores;
        }

        try {
            if (tabla_existe($db, 'seguimiento_agentes')) {
                foreach (seguimientoAgentesEjecutarFilas($db, 'SELECT DISTINCT id_previsita FROM seguimiento_agentes') as $fila) {
                    $indicadores['agentes'][(int)$fila['id_previsita']] = true;
                }
            }
            if (tabla_existe($db, 'seguimiento_obras')) {
                foreach (seguimientoAgentesEjecutarFilas($db, 'SELECT id_previsita FROM seguimiento_obras') as $fila) {
                    $indicadores['obras'][(int)$fila['id_previsita']] = true;
                }
            }
        } catch (Throwable $e) {
            error_log('seguimientoAsignacionesIndicadores: ' . $e->getMessage());
        } finally {
            mysqli_close($db);
        }

        return $indicadores;
    }
}
