<?php

// Helpers de Seguimiento: asignacion de obra, Panel de analitica y (v2.0) asignacion manual de agentes con vigencia.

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

// ---------------------------------------------------------------------------------------------
// v2.0 (modelo hibrido): asignacion manual de agentes con vigencia.
// Recupera la implementacion de v1.7 (commit 732e86a) adaptada a seguimiento_agentes.vigente (migracion D):
//   - una relacion historica NO activa (vigente = 0) nunca cuenta como asignacion; reasignar un par existente la
//     reactiva (UNIQUE id_previsita + id_usuario), y la baja solo pone vigente = 0 (no se borran filas);
//   - sin obra vinculada o sin la columna vigente no se permiten altas;
//   - un mismo agente no puede quedar vigente en dos Seguimientos de la misma obra con periodos superpuestos;
//   - validacion y escritura se protegen con GET_LOCK por obra (las tablas son InnoDB y MyISAM mezcladas:
//     una transaccion no aporta atomicidad entre ellas).
// El modo del Seguimiento no se persiste: es manual si tiene al menos una asignacion vigente.
// ---------------------------------------------------------------------------------------------

if (!function_exists('seguimientoAgentesVigenciaDisponibleEnConexion')) {
    /**
     * Migracion D: true si seguimiento_agentes tiene la columna 'vigente'. Ausencia de estructura => false.
     * Un error SQL real NO se oculta: seguimientoAgentesEjecutarFilas lanza la excepcion.
     */
    function seguimientoAgentesVigenciaDisponibleEnConexion(mysqli $db): bool
    {
        $fila = seguimientoAgentesEjecutarFilas(
            $db,
            "
            SELECT COUNT(*) AS n
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
              AND table_name = 'seguimiento_agentes'
              AND column_name = 'vigente'
            "
        )[0] ?? ['n' => 0];

        return (int)$fila['n'] > 0;
    }
}

if (!function_exists('seguimientoAgentesPerfilesNoAsignables')) {
    /**
     * Perfiles (usuarios.perfil) que no se pueden incorporar como agentes de un Seguimiento. Comparacion
     * exacta del nombre: "Tecnico Administrativo" NO esta excluido. No afecta quien puede administrar ni el
     * calculo automatico (que no distingue perfiles).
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
     * Un usuario sin perfil es asignable. No se aplica a las asignaciones vigentes ya existentes.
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

if (!function_exists('seguimientoAgentesPeriodosSuperpuestos')) {
    /**
     * Funcion pura. Dos periodos inclusivos 'Y-m-d' se superponen si comparten al menos un dia.
     * Un fin nulo es un periodo abierto (sin fecha de finalizacion): se trata como sin limite superior.
     */
    function seguimientoAgentesPeriodosSuperpuestos(string $inicioA, ?string $finA, string $inicioB, ?string $finB): bool
    {
        return ($finA === null || $finA === '' || $inicioB <= $finA)
            && ($finB === null || $finB === '' || $inicioA <= $finB);
    }
}

if (!function_exists('seguimientoAgentesNombreBloqueoObra')) {
    function seguimientoAgentesNombreBloqueoObra(int $idObra): string
    {
        return 'admintech_seg_obra_' . $idObra;
    }
}

if (!function_exists('seguimientoAgentesAdquirirBloqueoObraEnConexion')) {
    /**
     * Exclusion mutua por obra (GET_LOCK, propio de la conexion: cada solicitud abre la suya y la cierra al terminar).
     * Protege la validacion de superposiciones y la escritura de asignaciones de agentes, vinculacion de obra y
     * fecha de finalizacion. Se toma UN solo bloqueo por operacion (no hay orden de bloqueos que invertir).
     * Devuelve false si no se pudo obtener (otra operacion en curso sobre la misma obra o error).
     */
    function seguimientoAgentesAdquirirBloqueoObraEnConexion(mysqli $db, int $idObra, int $segundos = 10): bool
    {
        $fila = seguimientoAgentesEjecutarFilas(
            $db,
            'SELECT GET_LOCK(?, ?) AS ok',
            'si',
            [seguimientoAgentesNombreBloqueoObra($idObra), $segundos]
        )[0] ?? ['ok' => null];

        return (int)($fila['ok'] ?? 0) === 1;
    }
}

if (!function_exists('seguimientoAgentesLiberarBloqueoObraEnConexion')) {
    // Best-effort: ademas, cerrar la conexion libera el bloqueo.
    function seguimientoAgentesLiberarBloqueoObraEnConexion(mysqli $db, int $idObra): void
    {
        try {
            seguimientoAgentesEjecutarFilas($db, 'SELECT RELEASE_LOCK(?) AS ok', 's', [seguimientoAgentesNombreBloqueoObra($idObra)]);
        } catch (Throwable $e) {
            error_log('seguimientoAgentesLiberarBloqueoObraEnConexion: ' . $e->getMessage());
        }
    }
}

if (!function_exists('seguimientoAgentesVigentesEnConexion')) {
    /** IDs de usuario con asignacion VIGENTE en el Seguimiento (vacio si la columna no existe). */
    function seguimientoAgentesVigentesEnConexion(mysqli $db, int $idPrevisita): array
    {
        if (!seguimientoAgentesVigenciaDisponibleEnConexion($db)) {
            return [];
        }
        $ids = [];
        foreach (seguimientoAgentesEjecutarFilas(
            $db,
            'SELECT id_usuario FROM seguimiento_agentes WHERE id_previsita = ? AND vigente = 1 ORDER BY id_usuario',
            'i',
            [$idPrevisita]
        ) as $fila) {
            $ids[] = (int)$fila['id_usuario'];
        }

        return $ids;
    }
}

if (!function_exists('seguimientoAgentesConflictosEnConexion')) {
    /**
     * R8. Asignaciones VIGENTES de los agentes indicados en OTROS Seguimientos de la misma obra, no eliminados y con
     * OC historica, cuyo periodo se superpone con [$inicio, $fin] (fin nulo = abierto). Misma elegibilidad que el
     * resolutor de titularidad (los Seguimientos con periodo invalido no compiten). Solo lectura.
     *
     * @return array [ ['id_previsita' => int, 'id_usuario' => int, 'inicio' => string, 'fin' => ?string], ... ] ordenado
     */
    function seguimientoAgentesConflictosEnConexion(mysqli $db, int $idObra, int $idPrevisita, array $idsAgentes, string $inicio, ?string $fin): array
    {
        $idsAgentes = array_values(array_unique(array_map('intval', $idsAgentes)));
        if (!$idsAgentes) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($idsAgentes), '?'));
        $filas = seguimientoAgentesEjecutarFilas(
            $db,
            "
            SELECT so.id_previsita, so.fecha_finalizacion, oc.inicio, sa.id_usuario
            FROM seguimiento_obras so
            INNER JOIN (
                SELECT id_previsita, DATE(MIN(created_at)) AS inicio
                FROM ordenes_compra
                GROUP BY id_previsita
            ) oc ON oc.id_previsita = so.id_previsita
            INNER JOIN previsitas p ON p.id_previsita = so.id_previsita
            INNER JOIN seguimiento_agentes sa ON sa.id_previsita = so.id_previsita AND sa.vigente = 1
            WHERE so.id_obra = ?
              AND so.id_previsita <> ?
              AND UPPER(TRIM(p.estado_visita)) <> 'ELIMINADA'
              AND sa.id_usuario IN ($marcas)
            ",
            'ii' . str_repeat('i', count($idsAgentes)),
            array_merge([$idObra, $idPrevisita], $idsAgentes)
        );

        $conflictos = [];
        foreach ($filas as $fila) {
            $inicioOtro = (string)$fila['inicio'];
            $finOtro = ($fila['fecha_finalizacion'] ?? null) !== null ? (string)$fila['fecha_finalizacion'] : null;
            if ($finOtro !== null && $finOtro < $inicioOtro) {
                continue; // periodo invalido: no compite
            }
            if (seguimientoAgentesPeriodosSuperpuestos($inicio, $fin, $inicioOtro, $finOtro)) {
                $conflictos[] = [
                    'id_previsita' => (int)$fila['id_previsita'],
                    'id_usuario' => (int)$fila['id_usuario'],
                    'inicio' => $inicioOtro,
                    'fin' => $finOtro,
                ];
            }
        }
        usort($conflictos, static fn(array $a, array $b): int => [$a['id_previsita'], $a['id_usuario']] <=> [$b['id_previsita'], $b['id_usuario']]);

        return $conflictos;
    }
}

if (!function_exists('seguimientoAgentesMensajeConflictos')) {
    // Texto para el usuario: que agente, en que Seguimiento y con que periodo. Solo datos de la propia operacion.
    function seguimientoAgentesMensajeConflictos(array $conflictos, string $contexto): string
    {
        $partes = [];
        foreach (array_slice($conflictos, 0, 3) as $c) {
            $fin = $c['fin'] !== null ? $c['fin'] : 'sin fecha de finalizacion';
            $partes[] = 'el agente ' . $c['id_usuario'] . ' en el seguimiento ' . $c['id_previsita'] . ' (periodo ' . $c['inicio'] . ' a ' . $fin . ')';
        }
        $mas = count($conflictos) > 3 ? ' y ' . (count($conflictos) - 3) . ' mas' : '';

        return $contexto . ' ya hay asignaciones manuales vigentes en la misma obra con periodos superpuestos: '
            . implode('; ', $partes) . $mas . '.';
    }
}

if (!function_exists('seguimientoAgentesObraDelSeguimientoEnConexion')) {
    /** Obra vinculada (id y nombre) o null. */
    function seguimientoAgentesObraDelSeguimientoEnConexion(mysqli $db, int $idPrevisita): ?array
    {
        $fila = seguimientoAgentesEjecutarFilas(
            $db,
            'SELECT so.id_obra, o.obra_nombre FROM seguimiento_obras so LEFT JOIN obras o ON o.obra_id = so.id_obra WHERE so.id_previsita = ? LIMIT 1',
            'i',
            [$idPrevisita]
        )[0] ?? null;
        if (!$fila) {
            return null;
        }
        $idObra = (int)$fila['id_obra'];
        $nombre = trim((string)($fila['obra_nombre'] ?? ''));

        return ['id_obra' => $idObra, 'nombre' => $nombre !== '' ? $nombre : 'Obra #' . $idObra];
    }
}

if (!function_exists('seguimientoAgentesListarEnConexion')) {
    /**
     * Asignados VIGENTES (siempre, aunque el agente se haya desactivado o cambiado de perfil despues) y agentes
     * seleccionables (elegibles segun seguimientoAgentesMotivoNoAsignable, sin los vigentes: los que tienen una
     * relacion historica inactiva pueden reasignarse). Sin N+1: dos consultas fijas.
     */
    function seguimientoAgentesListarEnConexion(mysqli $db, int $idPrevisita, bool $incluirSeleccionables, bool $vigenciaDisponible): array
    {
        $asignados = [];
        if ($vigenciaDisponible) {
            $filasAsignados = seguimientoAgentesEjecutarFilas(
                $db,
                "
                SELECT sa.id_usuario, u.apellidos, u.nombres, u.estado
                FROM seguimiento_agentes sa
                LEFT JOIN usuarios u ON u.id_usuario = sa.id_usuario
                WHERE sa.id_previsita = ? AND sa.vigente = 1
                ORDER BY (u.apellidos IS NULL) ASC, u.apellidos ASC, u.nombres ASC, sa.id_usuario ASC
                ",
                'i',
                [$idPrevisita]
            );
            foreach ($filasAsignados as $fila) {
                $idUsuario = (int)$fila['id_usuario'];
                $asignados[] = [
                    'id_usuario' => $idUsuario,
                    'nombre' => seguimientoAgentesNombre($fila, $idUsuario),
                    'activo' => (string)($fila['estado'] ?? '') === 'Activo',
                ];
            }
        }

        $seleccionables = [];
        if ($incluirSeleccionables && $vigenciaDisponible) {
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
                        AND sa.vigente = 1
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
    /**
     * Datos del modal. 'modo' deriva de las asignaciones vigentes. Una alta exige OC cargada, obra vinculada y la
     * migracion D; 'motivo_sin_alta' explica la restriccion (null si se puede asignar). Quitar siempre se permite.
     */
    function seguimientoAgentesConstruirDatosEnConexion(mysqli $db, int $idPrevisita, bool $ocCargada, ?bool $vigenciaDisponible = null): array
    {
        $vigenciaDisponible ??= seguimientoAgentesVigenciaDisponibleEnConexion($db);
        $obra = seguimientoAgentesObraDelSeguimientoEnConexion($db, $idPrevisita);

        $motivoSinAlta = null;
        if (!$vigenciaDisponible) {
            $motivoSinAlta = 'migracion_pendiente';
        } elseif (!$ocCargada) {
            $motivoSinAlta = 'sin_oc_cargada';
        } elseif ($obra === null) {
            $motivoSinAlta = 'sin_obra';
        }

        $listas = seguimientoAgentesListarEnConexion($db, $idPrevisita, $motivoSinAlta === null, $vigenciaDisponible);

        return [
            'id_previsita' => $idPrevisita,
            'oc_cargada' => $ocCargada,
            'asignacion_disponible' => $vigenciaDisponible,
            'modo' => $listas['asignados'] ? 'manual' : 'automatico',
            'obra' => $obra,
            'motivo_sin_alta' => $motivoSinAlta,
            'asignados' => $listas['asignados'],
            'seleccionables' => $listas['seleccionables'],
        ];
    }
}

if (!function_exists('seguimientoAgentesAuditar')) {
    /**
     * Auditoria con el mecanismo vigente (clase Auditoria). Best-effort: no revierte la operacion.
     * tipo: 'alta' (nueva asignacion), 'modificacion' (reactivacion de una relacion historica), 'baja' (vigente = 0).
     */
    function seguimientoAgentesAuditar(mysqli $db, string $tipo, array $actor, string $descripcion, string $datosPrevios = ''): void
    {
        try {
            $auditoria = new Auditoria($db);
            $idUsuario = (int)($actor['id_usuario'] ?? 0);
            $email = (string)($actor['email'] ?? '');
            $perfil = (string)($actor['perfil'] ?? '');
            $url = (string)($_SERVER['REQUEST_URI'] ?? '');

            if ($tipo === 'alta') {
                $auditoria->registrarAlta($idUsuario, $email, $perfil, 'SEGUIMIENTO - AGENTES', $url, $descripcion);
            } elseif ($tipo === 'modificacion') {
                $auditoria->registrarModificacion($idUsuario, $email, $perfil, 'SEGUIMIENTO - AGENTES', $url, $descripcion, $datosPrevios);
            } else {
                $auditoria->registrarBorrado($idUsuario, $email, $perfil, 'SEGUIMIENTO - AGENTES', $url, $descripcion);
            }
        } catch (Throwable $e) {
            error_log('seguimientoAgentesAuditar: ' . $e->getMessage());
        }
    }
}

if (!function_exists('seguimientoAgentesEscribir')) {
    /**
     * Ejecuta UNA sentencia de escritura preparada (INSERT/UPDATE). Unico punto de escritura de las asignaciones de
     * agentes. No lanza por errores del servidor: informa errno/error para que el llamador distinga un duplicado (1062)
     * de un fallo real, que NO se oculta.
     *
     * @return array ['ok' => bool, 'afectadas' => int, 'errno' => int, 'error' => string]
     */
    function seguimientoAgentesEscribir(mysqli $db, string $sql, string $tipos, array $params): array
    {
        $stmt = mysqli_prepare($db, $sql);
        if (!$stmt) {
            return ['ok' => false, 'afectadas' => 0, 'errno' => (int)mysqli_errno($db), 'error' => 'No se pudo preparar la sentencia: ' . mysqli_error($db)];
        }

        try {
            mysqli_stmt_bind_param($stmt, $tipos, ...$params);
            $ok = mysqli_stmt_execute($stmt);
            $resultado = [
                'ok' => (bool)$ok,
                'afectadas' => $ok ? (int)mysqli_stmt_affected_rows($stmt) : 0,
                'errno' => (int)mysqli_stmt_errno($stmt),
                'error' => (string)mysqli_stmt_error($stmt),
            ];
        } catch (mysqli_sql_exception $e) {
            $resultado = ['ok' => false, 'afectadas' => 0, 'errno' => (int)$e->getCode(), 'error' => $e->getMessage()];
        } finally {
            mysqli_stmt_close($stmt);
        }

        return $resultado;
    }
}

if (!function_exists('seguimientoAgentesMensajeMigracion')) {
    function seguimientoAgentesMensajeMigracion(): string
    {
        return 'La asignacion manual de agentes aun no esta disponible: falta ejecutar la migracion que agrega la vigencia de las asignaciones.';
    }
}

if (!function_exists('seguimientoAgentesObtener')) {
    /** Consulta (solo lectura): asignados vigentes + seleccionables del Seguimiento y modo actual. */
    function seguimientoAgentesObtener(int $idPrevisita): array
    {
        $db = seguimientoAgentesAbrirConexion();

        try {
            if (!tabla_existe($db, 'seguimiento_agentes')) {
                return seguimientoAgentesResultado(false, 503, seguimientoAgentesMensajeMigracion());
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
    /**
     * Alta de una asignacion manual vigente (persistencia inmediata). Revalida TODO dentro del bloqueo de la obra:
     * migracion, OC cargada, obra vinculada, elegibilidad del agente y superposiciones (R8). Si existe una relacion
     * historica inactiva del mismo par la reactiva (preserva id_usuario_alta y created_at originales). Una asignacion
     * ya vigente no cambia nada ni genera auditoria.
     */
    function seguimientoAgentesAsignar(int $idPrevisita, int $idAgente, array $actor): array
    {
        $db = seguimientoAgentesAbrirConexion();
        $idObraBloqueada = null;

        try {
            if (!tabla_existe($db, 'seguimiento_agentes') || !seguimientoAgentesVigenciaDisponibleEnConexion($db)) {
                return seguimientoAgentesResultado(false, 503, seguimientoAgentesMensajeMigracion());
            }

            // La obra se lee para saber QUE obra bloquear; todo se vuelve a leer y validar con el bloqueo tomado.
            $obraPrevia = seguimientoAgentesObraDelSeguimientoEnConexion($db, $idPrevisita);
            if ($obraPrevia === null) {
                if (seguimientoAgentesEstadoSeguimientoEnConexion($db, $idPrevisita) === null) {
                    return seguimientoAgentesResultado(false, 404, 'No se encontro el seguimiento solicitado.');
                }

                return seguimientoAgentesResultado(false, 409, 'El seguimiento no tiene una obra vinculada: vincule una obra antes de asignar agentes.');
            }
            if (!seguimientoAgentesAdquirirBloqueoObraEnConexion($db, (int)$obraPrevia['id_obra'])) {
                return seguimientoAgentesResultado(false, 503, 'Hay otra operacion en curso sobre la misma obra. Intente nuevamente en unos instantes.');
            }
            $idObraBloqueada = (int)$obraPrevia['id_obra'];

            $seguimiento = seguimientoAgentesEstadoSeguimientoEnConexion($db, $idPrevisita);
            if ($seguimiento === null) {
                return seguimientoAgentesResultado(false, 404, 'No se encontro el seguimiento solicitado.');
            }
            if (!$seguimiento['oc_cargada']) {
                return seguimientoAgentesResultado(false, 409, 'La Orden de compra del seguimiento no esta en estado cargada.');
            }
            $obra = seguimientoAgentesObraDelSeguimientoEnConexion($db, $idPrevisita);
            if ($obra === null || (int)$obra['id_obra'] !== $idObraBloqueada) {
                return seguimientoAgentesResultado(false, 409, 'La obra vinculada al seguimiento cambio durante la operacion. Intente nuevamente.');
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
            $motivo = seguimientoAgentesMotivoNoAsignable($agente);
            if ($motivo === 'inactivo') {
                return seguimientoAgentesResultado(false, 409, 'El agente seleccionado no esta activo.');
            }
            if ($motivo === 'perfil') {
                return seguimientoAgentesResultado(false, 409, 'El perfil del usuario seleccionado no puede asignarse como agente.');
            }

            $relacion = seguimientoAgentesEjecutarFilas(
                $db,
                'SELECT id_seguimiento_agente, vigente FROM seguimiento_agentes WHERE id_previsita = ? AND id_usuario = ? LIMIT 1',
                'ii',
                [$idPrevisita, $idAgente]
            )[0] ?? null;
            if ($relacion && (int)$relacion['vigente'] === 1) {
                return seguimientoAgentesResultado(false, 409, 'El agente ya esta asignado a este seguimiento.');
            }

            // R8: el periodo del Seguimiento va desde su inicio historico hasta su fecha de finalizacion (o sin limite).
            $inicio = seguimientoJornalesFechaInicioEnConexion($db, $idPrevisita);
            if ($inicio === null) {
                return seguimientoAgentesResultado(false, 409, 'El seguimiento no tiene una Orden de compra historica que defina su periodo.');
            }
            $filaFin = seguimientoAgentesEjecutarFilas(
                $db,
                'SELECT fecha_finalizacion FROM seguimiento_obras WHERE id_previsita = ? LIMIT 1',
                'i',
                [$idPrevisita]
            )[0] ?? [];
            $fin = ($filaFin['fecha_finalizacion'] ?? null) !== null ? (string)$filaFin['fecha_finalizacion'] : null;
            $conflictos = seguimientoAgentesConflictosEnConexion($db, $idObraBloqueada, $idPrevisita, [$idAgente], $inicio, $fin);
            if ($conflictos) {
                return seguimientoAgentesResultado(false, 409, seguimientoAgentesMensajeConflictos($conflictos, 'No se puede asignar al agente:'));
            }

            $idUsuarioAlta = (int)($actor['id_usuario'] ?? 0);
            $idUsuarioAlta = $idUsuarioAlta > 0 ? $idUsuarioAlta : null;
            $nombreAgente = seguimientoAgentesNombre($agente, $idAgente);
            $primera = count(seguimientoAgentesVigentesEnConexion($db, $idPrevisita)) === 0;
            $sufijoModo = $primera ? ' El seguimiento paso a modo manual.' : '';

            if ($relacion) {
                // Reactivacion: se conservan id_usuario_alta y created_at originales; la auditoria registra al responsable.
                $escritura = seguimientoAgentesEscribir(
                    $db,
                    'UPDATE seguimiento_agentes SET vigente = 1 WHERE id_seguimiento_agente = ? AND vigente = 0 LIMIT 1',
                    'i',
                    [(int)$relacion['id_seguimiento_agente']]
                );
                if (!$escritura['ok']) {
                    throw new RuntimeException('No se pudo reactivar la asignacion: ' . $escritura['error']);
                }
                if ($escritura['afectadas'] < 1) {
                    return seguimientoAgentesResultado(false, 409, 'El agente ya esta asignado a este seguimiento.');
                }

                seguimientoAgentesAuditar(
                    $db,
                    'modificacion',
                    $actor,
                    'Reactivo la asignacion del agente ' . $idAgente . ' (' . $nombreAgente . ') en el seguimiento ' . $idPrevisita . '.' . $sufijoModo,
                    'Asignacion historica inactiva (vigente = 0)'
                );
            } else {
                $escritura = seguimientoAgentesEscribir(
                    $db,
                    'INSERT INTO seguimiento_agentes (id_previsita, id_usuario, id_usuario_alta, vigente) VALUES (?, ?, ?, 1)',
                    'iii',
                    [$idPrevisita, $idAgente, $idUsuarioAlta]
                );
                if (!$escritura['ok'] && $escritura['errno'] === 1062) {
                    // La UNIQUE (id_previsita, id_usuario) impide la segunda fila del mismo par.
                    return seguimientoAgentesResultado(false, 409, 'El agente ya esta asignado a este seguimiento.');
                }
                if (!$escritura['ok']) {
                    throw new RuntimeException('No se pudo registrar la asignacion: ' . $escritura['error']);
                }

                seguimientoAgentesAuditar(
                    $db,
                    'alta',
                    $actor,
                    'Asigno al agente ' . $idAgente . ' (' . $nombreAgente . ') al seguimiento ' . $idPrevisita . '.' . $sufijoModo
                );
            }

            return seguimientoAgentesResultado(
                true,
                200,
                'Agente asignado.',
                seguimientoAgentesConstruirDatosEnConexion($db, $idPrevisita, true, true)
            );
        } finally {
            if ($idObraBloqueada !== null) {
                seguimientoAgentesLiberarBloqueoObraEnConexion($db, $idObraBloqueada);
            }
            mysqli_close($db);
        }
    }
}

if (!function_exists('seguimientoAgentesQuitar')) {
    /**
     * Baja de UNA asignacion (id_previsita + id_usuario): vigente = 0, sin borrar la fila. No toca usuarios ni otras
     * asignaciones. No exige OC cargada (H4: cerrar vinculaciones existentes se permite aunque el Seguimiento haya
     * perdido la OC) ni obra vinculada. Una asignacion que no esta vigente no cambia nada ni genera auditoria.
     */
    function seguimientoAgentesQuitar(int $idPrevisita, int $idAgente, array $actor): array
    {
        $db = seguimientoAgentesAbrirConexion();
        $idObraBloqueada = null;

        try {
            if (!tabla_existe($db, 'seguimiento_agentes') || !seguimientoAgentesVigenciaDisponibleEnConexion($db)) {
                return seguimientoAgentesResultado(false, 503, seguimientoAgentesMensajeMigracion());
            }

            // Con obra vinculada se serializa con el resto de las operaciones de la obra.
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
                SELECT sa.id_seguimiento_agente, u.apellidos, u.nombres
                FROM seguimiento_agentes sa
                LEFT JOIN usuarios u ON u.id_usuario = sa.id_usuario
                WHERE sa.id_previsita = ? AND sa.id_usuario = ? AND sa.vigente = 1
                LIMIT 1
                ",
                'ii',
                [$idPrevisita, $idAgente]
            )[0] ?? null;
            if (!$asignacion) {
                return seguimientoAgentesResultado(false, 404, 'El agente no esta asignado a este seguimiento.');
            }

            $ultima = count(seguimientoAgentesVigentesEnConexion($db, $idPrevisita)) === 1;

            $escritura = seguimientoAgentesEscribir(
                $db,
                'UPDATE seguimiento_agentes SET vigente = 0 WHERE id_seguimiento_agente = ? AND vigente = 1 LIMIT 1',
                'i',
                [(int)$asignacion['id_seguimiento_agente']]
            );
            if (!$escritura['ok']) {
                throw new RuntimeException('No se pudo dar de baja la asignacion: ' . $escritura['error']);
            }
            if ($escritura['afectadas'] < 1) {
                return seguimientoAgentesResultado(false, 404, 'El agente no esta asignado a este seguimiento.');
            }

            seguimientoAgentesAuditar(
                $db,
                'baja',
                $actor,
                'Quito al agente ' . $idAgente . ' (' . seguimientoAgentesNombre($asignacion, $idAgente) . ') del seguimiento ' . $idPrevisita
                    . ' (baja logica: la relacion se conserva inactiva).' . ($ultima ? ' El seguimiento volvio a modo automatico.' : '')
            );

            return seguimientoAgentesResultado(
                true,
                200,
                'Asignacion eliminada.',
                // Sin OC cargada, sin obra o sin migracion no se devuelven agentes seleccionables (no se puede incorporar).
                seguimientoAgentesConstruirDatosEnConexion($db, $idPrevisita, $seguimiento['oc_cargada'], true)
            );
        } finally {
            if ($idObraBloqueada !== null) {
                seguimientoAgentesLiberarBloqueoObraEnConexion($db, $idObraBloqueada);
            }
            mysqli_close($db);
        }
    }
}

if (!function_exists('seguimientoAgentesIndicadores')) {
    /**
     * Una lectura por listado, nunca por fila: Seguimientos en modo manual (al menos una asignacion vigente).
     * Ante un fallo o sin la migracion devuelve el mapa vacio.
     *
     * @return array ['disponible' => bool, 'manuales' => [id_previsita => true]]
     */
    function seguimientoAgentesIndicadores(): array
    {
        $resultado = ['disponible' => false, 'manuales' => []];

        try {
            $db = seguimientoAgentesAbrirConexion();
        } catch (Throwable $e) {
            error_log('seguimientoAgentesIndicadores: ' . $e->getMessage());

            return $resultado;
        }

        try {
            if (seguimientoAgentesVigenciaDisponibleEnConexion($db)) {
                $resultado['disponible'] = true;
                foreach (seguimientoAgentesEjecutarFilas($db, 'SELECT DISTINCT id_previsita FROM seguimiento_agentes WHERE vigente = 1') as $fila) {
                    $resultado['manuales'][(int)$fila['id_previsita']] = true;
                }
            }
        } catch (Throwable $e) {
            error_log('seguimientoAgentesIndicadores: ' . $e->getMessage());
        } finally {
            mysqli_close($db);
        }

        return $resultado;
    }
}

// El calculo de periodos (D1) vive en el modelo de jornales, que a su vez usa los helpers de este archivo.
require_once __DIR__ . '/seguimientoJornalesModel.php';
