<?php

// Asignacion de UNA obra (modulo Obras) a un Seguimiento, identificado por id_previsita.
// ETAPA 2: solo administra la relacion. No calcula jornales ni modifica Obras/AEO/Novedades.
// La cardinalidad maxima (una obra por Seguimiento) la garantiza UNIQUE(id_previsita) en la tabla;
// la validez de los identificadores se controla aqui (previsitas es MyISAM: sin FK).
// La tabla seguimiento_obras la crea la migracion 2026-12-09-B; este modelo nunca la crea.
// Reutiliza los helpers de la Etapa 1 (conexion, filas, resultado y estado de OC del Seguimiento).
// ETAPA 3: tambien administra la fecha de finalizacion opcional de la vinculacion (columna fecha_finalizacion,
// migracion 2026-12-09-C). Es el ultimo dia efectivo de ejecucion del Seguimiento y acota el calculo de jornales.
// Se elimina junto con la vinculacion: una nueva asignacion de obra comienza sin fecha.

require_once __DIR__ . '/seguimientoAgentesModel.php';
require_once __DIR__ . '/seguimientoJornalesModel.php';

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
        // Antes de la migracion 2026-12-09-C la columna no existe: se lee solo si esta.
        $columnaFecha = columna_existe($db, 'seguimiento_obras', 'fecha_finalizacion');
        $selectFecha = $columnaFecha ? 'so.fecha_finalizacion' : 'NULL AS fecha_finalizacion';

        $fila = seguimientoAgentesEjecutarFilas(
            $db,
            "
            SELECT so.id_obra, {$selectFecha}, o.obra_nombre, o.obra_estado, o.obra_log_accion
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
                'fecha_finalizacion' => $fila['fecha_finalizacion'] !== null ? (string)$fila['fecha_finalizacion'] : null,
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

        return ['obra' => $obra, 'seleccionables' => $seleccionables, 'columna_fecha' => $columnaFecha];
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
            // Fecha de finalizacion: limites validos para el selector (inicio = primera OC historica; maximo = hoy).
            // Sin la columna (migracion pendiente) la fecha no se puede informar: no es lo mismo que NULL persistido.
            'fecha_finalizacion_disponible' => $datos['columna_fecha'],
            'fecha_inicio' => seguimientoJornalesFechaInicioEnConexion($db, $idPrevisita),
            'fecha_hoy' => date('Y-m-d'),
        ];
    }
}

if (!function_exists('seguimientoObraAuditar')) {
    // Auditoria con el mecanismo vigente (clase Auditoria). Best-effort: no revierte la asignacion.
    function seguimientoObraAuditar(mysqli $db, string $tipo, array $actor, string $descripcion, string $datosPrevios = ''): void
    {
        try {
            $auditoria = new Auditoria($db);
            $idUsuario = (int)($actor['id_usuario'] ?? 0);
            $email = (string)($actor['email'] ?? '');
            $perfil = (string)($actor['perfil'] ?? '');
            $url = (string)($_SERVER['REQUEST_URI'] ?? '');

            if ($tipo === 'alta') {
                $auditoria->registrarAlta($idUsuario, $email, $perfil, 'SEGUIMIENTO - OBRA', $url, $descripcion);
            } elseif ($tipo === 'modificacion') {
                $auditoria->registrarModificacion($idUsuario, $email, $perfil, 'SEGUIMIENTO - OBRA', $url, $descripcion, $datosPrevios);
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
        $idObraBloqueada = null;

        try {
            if (!tabla_existe($db, 'seguimiento_obras')) {
                return seguimientoAgentesResultado(false, 503, 'La asignacion de obra aun no esta disponible: falta ejecutar la migracion.');
            }

            // v2.0: vinculacion y validacion de asignaciones manuales se serializan por obra (misma exclusion que las
            // altas de agentes y los cambios de fecha); todo se lee y valida con el bloqueo tomado.
            if (!seguimientoAgentesAdquirirBloqueoObraEnConexion($db, $idObra)) {
                return seguimientoAgentesResultado(false, 503, 'Hay otra operacion en curso sobre la misma obra. Intente nuevamente en unos instantes.');
            }
            $idObraBloqueada = $idObra;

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

            // R8/R14: las asignaciones manuales vigentes conservadas se revalidan al vincular la obra. La vinculacion
            // nueva no tiene fecha de finalizacion (periodo abierto desde la primera OC historica).
            $vigentesPropias = seguimientoAgentesVigentesEnConexion($db, $idPrevisita);
            if ($vigentesPropias) {
                $inicioPropio = seguimientoJornalesFechaInicioEnConexion($db, $idPrevisita);
                if ($inicioPropio !== null) {
                    $conflictos = seguimientoAgentesConflictosEnConexion($db, $idObra, $idPrevisita, $vigentesPropias, $inicioPropio, null);
                    if ($conflictos) {
                        return seguimientoAgentesResultado(false, 409, seguimientoAgentesMensajeConflictos($conflictos, 'No se puede vincular la obra:'));
                    }
                }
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
            if ($idObraBloqueada !== null) {
                seguimientoAgentesLiberarBloqueoObraEnConexion($db, $idObraBloqueada);
            }
            mysqli_close($db);
        }
    }
}

if (!function_exists('seguimientoObraQuitar')) {
    /**
     * Baja de la vinculacion (id_previsita + id_obra). No toca el registro de la obra.
     * No exige OC cargada (cierre de una vinculacion existente); asignar una obra si la exige.
     */
    function seguimientoObraQuitar(int $idPrevisita, int $idObra, array $actor): array
    {
        $db = seguimientoAgentesAbrirConexion();
        $idObraBloqueada = null;

        try {
            if (!tabla_existe($db, 'seguimiento_obras')) {
                return seguimientoAgentesResultado(false, 503, 'La asignacion de obra aun no esta disponible: falta ejecutar la migracion.');
            }

            // v2.0: se serializa con las altas de agentes y los cambios de fecha de la misma obra. Las asignaciones
            // manuales vigentes NO se borran ni desactivan: se conservan y se revalidan al vincular una obra (R14).
            if (!seguimientoAgentesAdquirirBloqueoObraEnConexion($db, $idObra)) {
                return seguimientoAgentesResultado(false, 503, 'Hay otra operacion en curso sobre la misma obra. Intente nuevamente en unos instantes.');
            }
            $idObraBloqueada = $idObra;

            $seguimiento = seguimientoAgentesEstadoSeguimientoEnConexion($db, $idPrevisita);
            if ($seguimiento === null) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro el seguimiento solicitado.');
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
                seguimientoObraConstruirDatosEnConexion($db, $idPrevisita, $seguimiento['oc_cargada'])
            );
        } finally {
            if ($idObraBloqueada !== null) {
                seguimientoAgentesLiberarBloqueoObraEnConexion($db, $idObraBloqueada);
            }
            mysqli_close($db);
        }
    }
}

if (!function_exists('seguimientoObraActualizarFechaFinalizacion')) {
    /**
     * Informa, modifica o borra (fecha vacia) la fecha de finalizacion de la obra vinculada (persistencia inmediata).
     * Revalida en el servidor: tabla y columna, Seguimiento existente, obra efectivamente vinculada y fecha valida
     * (no anterior al inicio D1 ni posterior a hoy). Audita valor anterior y posterior.
     * No exige OC cargada: informar la finalizacion es parte del cierre de una vinculacion existente.
     */
    function seguimientoObraActualizarFechaFinalizacion(int $idPrevisita, $fecha, array $actor): array
    {
        $db = seguimientoAgentesAbrirConexion();
        $idObraBloqueada = null;

        try {
            if (!tabla_existe($db, 'seguimiento_obras') || !columna_existe($db, 'seguimiento_obras', 'fecha_finalizacion')) {
                return seguimientoAgentesResultado(false, 503, 'La fecha de finalizacion aun no esta disponible: falta ejecutar la migracion.');
            }

            // v2.0: la fecha delimita el periodo y por lo tanto las superposiciones de asignaciones manuales: se serializa
            // con las demas operaciones de la obra. La obra se lee para saber cual bloquear y se vuelve a leer con el bloqueo.
            $obraPrevia = seguimientoAgentesObraDelSeguimientoEnConexion($db, $idPrevisita);
            if ($obraPrevia !== null) {
                if (!seguimientoAgentesAdquirirBloqueoObraEnConexion($db, (int)$obraPrevia['id_obra'])) {
                    return seguimientoAgentesResultado(false, 503, 'Hay otra operacion en curso sobre la misma obra. Intente nuevamente en unos instantes.');
                }
                $idObraBloqueada = (int)$obraPrevia['id_obra'];
            }

            $seguimiento = seguimientoAgentesEstadoSeguimientoEnConexion($db, $idPrevisita);
            if ($seguimiento === null) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro el seguimiento solicitado.');
            }

            $asignacion = seguimientoAgentesEjecutarFilas(
                $db,
                "
                SELECT so.id_obra, so.fecha_finalizacion, o.obra_nombre
                FROM seguimiento_obras so
                LEFT JOIN obras o ON o.obra_id = so.id_obra
                WHERE so.id_previsita = ?
                LIMIT 1
                ",
                'i',
                [$idPrevisita]
            )[0] ?? null;
            if (!$asignacion) {
                return seguimientoAgentesResultado(false, 409, 'El seguimiento no tiene una obra asignada.');
            }

            $validacion = seguimientoJornalesValidarFechaFinalizacion(
                $fecha,
                seguimientoJornalesFechaInicioEnConexion($db, $idPrevisita),
                date('Y-m-d')
            );
            if (!$validacion['ok']) {
                return seguimientoAgentesResultado(false, (int)$validacion['status'], (string)$validacion['msg']);
            }

            $idObra = (int)$asignacion['id_obra'];
            if ($idObraBloqueada !== $idObra) {
                return seguimientoAgentesResultado(false, 409, 'La obra vinculada al seguimiento cambio durante la operacion. Intente nuevamente.');
            }
            $anterior = $asignacion['fecha_finalizacion'] !== null ? (string)$asignacion['fecha_finalizacion'] : null;
            $nueva = $validacion['fecha'];

            if ($anterior === $nueva) {
                return seguimientoAgentesResultado(
                    true,
                    200,
                    'Sin cambios.',
                    seguimientoObraConstruirDatosEnConexion($db, $idPrevisita, $seguimiento['oc_cargada'])
                );
            }

            // R8: el periodo nuevo no puede superponerse con asignaciones manuales vigentes de los mismos agentes en
            // otros Seguimientos de la obra. Se evalua el periodo NUEVO: acortarlo puede resolver un conflicto previo.
            $vigentesPropias = seguimientoAgentesVigentesEnConexion($db, $idPrevisita);
            if ($vigentesPropias) {
                $inicioPropio = seguimientoJornalesFechaInicioEnConexion($db, $idPrevisita);
                if ($inicioPropio !== null) {
                    $conflictos = seguimientoAgentesConflictosEnConexion($db, $idObra, $idPrevisita, $vigentesPropias, $inicioPropio, $nueva);
                    if ($conflictos) {
                        return seguimientoAgentesResultado(false, 409, seguimientoAgentesMensajeConflictos($conflictos, 'No se puede modificar la fecha de finalizacion:'));
                    }
                }
            }

            $stmt = mysqli_prepare(
                $db,
                'UPDATE seguimiento_obras SET fecha_finalizacion = ? WHERE id_previsita = ? AND id_obra = ? LIMIT 1'
            );
            if (!$stmt) {
                throw new RuntimeException('No se pudo preparar la actualizacion: ' . mysqli_error($db));
            }
            mysqli_stmt_bind_param($stmt, 'sii', $nueva, $idPrevisita, $idObra);
            $actualizado = mysqli_stmt_execute($stmt);
            $errorUpdate = mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);

            if (!$actualizado) {
                throw new RuntimeException('No se pudo actualizar la fecha de finalizacion: ' . $errorUpdate);
            }

            seguimientoObraAuditar(
                $db,
                'modificacion',
                $actor,
                'Modifico la fecha de finalizacion del seguimiento ' . $idPrevisita
                    . ' (obra ' . $idObra . ' - ' . seguimientoObraNombre($asignacion, $idObra) . '): '
                    . ($anterior ?? 'sin fecha') . ' -> ' . ($nueva ?? 'sin fecha'),
                'Fecha de finalizacion anterior: ' . ($anterior ?? 'sin fecha')
            );

            return seguimientoAgentesResultado(
                true,
                200,
                $nueva === null ? 'Fecha de finalizacion eliminada.' : 'Fecha de finalizacion guardada.',
                seguimientoObraConstruirDatosEnConexion($db, $idPrevisita, $seguimiento['oc_cargada'])
            );
        } finally {
            if ($idObraBloqueada !== null) {
                seguimientoAgentesLiberarBloqueoObraEnConexion($db, $idObraBloqueada);
            }
            mysqli_close($db);
        }
    }
}

if (!function_exists('seguimientoObraIndicadores')) {
    /**
     * Una lectura de vinculaciones por listado, nunca por fila. Ante un fallo, devuelve un mapa vacio.
     */
    function seguimientoObraIndicadores(): array
    {
        $indicadores = [];

        try {
            $db = seguimientoAgentesAbrirConexion();
        } catch (Throwable $e) {
            error_log('seguimientoObraIndicadores: ' . $e->getMessage());

            return $indicadores;
        }

        try {
            if (tabla_existe($db, 'seguimiento_obras')) {
                foreach (seguimientoAgentesEjecutarFilas($db, 'SELECT id_previsita FROM seguimiento_obras') as $fila) {
                    $indicadores[(int)$fila['id_previsita']] = true;
                }
            }
        } catch (Throwable $e) {
            error_log('seguimientoObraIndicadores: ' . $e->getMessage());
        } finally {
            mysqli_close($db);
        }

        return $indicadores;
    }
}
