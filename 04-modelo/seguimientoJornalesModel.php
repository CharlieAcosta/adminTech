<?php

// Calculo de JORNALES UTILIZADOS de un Seguimiento (ETAPA 3 del Panel de analitica).
// SOLO LECTURA: nunca escribe en AEO, Novedades, Obras, asignaciones ni presupuestos.
//
// Estructura (de lo puro a lo que toca la base):
//   1. Funciones puras (sin BD, comprobables en memoria): codigos, novedades, fichajes, periodo,
//      distribucion y clasificacion de cada jornada agente-fecha.
//   2. seguimientoJornalesImputar(): orquestacion pura sobre datos ya leidos.
//   3. Lectura agrupada de datos (constante de consultas, sin N+1) y adaptacion de la respuesta.
//
// Reglas aprobadas (D1..D9): ver PROMPT 11. Resumen:
//   - Inicio = menor created_at de TODAS las OC del id_previsita; fin = fecha_finalizacion o hoy (inclusivos).
//   - El taller se excluye por completo de obras efectivas, numerador, denominador y superposiciones.
//   - Solo cuentan 12 codigos de trabajo; el multiplicador (paga) se lee de novedad_codigos_2.
//   - Jornales de una obra = equivalente de la novedad * segundos en la obra / segundos en todas las obras efectivas.
//   - Lo que no puede imputarse con certeza queda PENDIENTE (no se descuenta del saldo ni se reparte).
//   - Se usan las asignaciones (agentes y obra) vigentes para todo el periodo.

require_once __DIR__ . '/seguimientoAgentesModel.php';

// ---------------------------------------------------------------------------------------------
// 1. FUNCIONES PURAS
// ---------------------------------------------------------------------------------------------

if (!function_exists('seguimientoJornalesCodigosComputables')) {
    /** Unico lugar donde se clasifica un codigo de novedad como trabajo efectivo (D5). */
    function seguimientoJornalesCodigosComputables(): array
    {
        return [
            'PRES', 'PRESSA', 'PRESDO', 'PRESFE', 'PRESAFE', 'PREDOFE',
            'MEJO', 'MEJOSA', 'MEJODO', 'MEJOFE', 'MEJOSAFE', 'MEJODOFE',
        ];
    }
}

if (!function_exists('seguimientoJornalesNombreTaller')) {
    /** Nombre del catalogo de Obras que identifica al taller cuando no hay ID configurado (D3). */
    function seguimientoJornalesNombreTaller(): string
    {
        return 'TALLER - MILLAN 853';
    }
}

if (!function_exists('seguimientoJornalesMotivosPendiente')) {
    /** Orden fijo y reproducible de los motivos de pendiente en la respuesta. */
    function seguimientoJornalesMotivosPendiente(): array
    {
        return [
            'conflicto_novedades',
            'multiplicador_inconsistente',
            'sin_aeo',
            'solo_taller',
            'fichajes_incompletos',
            'fichajes_invalidos',
            'superposicion',
            'jornada_nocturna_no_resoluble',
            'conflicto_entre_seguimientos',
        ];
    }
}

if (!function_exists('seguimientoJornalesNormalizarCodigo')) {
    // Mayusculas y sin espacios accidentales: "pres", " PRES" y "PRES" son el mismo codigo.
    function seguimientoJornalesNormalizarCodigo($codigo): string
    {
        return strtoupper((string)preg_replace('/\s+/', '', (string)$codigo));
    }
}

if (!function_exists('seguimientoJornalesEsCodigoComputable')) {
    function seguimientoJornalesEsCodigoComputable($codigo): bool
    {
        return in_array(seguimientoJornalesNormalizarCodigo($codigo), seguimientoJornalesCodigosComputables(), true);
    }
}

if (!function_exists('seguimientoJornalesMultiplicadorValido')) {
    // Multiplicador (paga) utilizable: numerico, finito y mayor que cero. Si no, null (nunca se inventa un valor).
    function seguimientoJornalesMultiplicadorValido($paga): ?float
    {
        if ($paga === null || $paga === '' || !is_numeric($paga)) {
            return null;
        }
        $valor = (float)$paga;

        return (is_finite($valor) && $valor > 0) ? $valor : null;
    }
}

if (!function_exists('seguimientoJornalesResolverNovedadDia')) {
    /**
     * D5 + D6. Recibe TODOS los codigos de novedad de un agente en una fecha (incluidos los no laborales,
     * para detectar contradicciones) y devuelve:
     *   estado: sin_novedad | no_computable | computable | conflicto | multiplicador_invalido
     *   equivalente: float|null (solo si computable)
     * Un mismo codigo repetido cuenta una sola vez; codigos distintos (trabajo/trabajo o trabajo/no laboral)
     * son conflicto. Nunca se elige la ultima, la mayor ni se suma.
     *
     * @param array $multiplicadores mapa CODIGO_NORMALIZADO => paga (de novedad_codigos_2)
     */
    function seguimientoJornalesResolverNovedadDia(array $codigos, array $multiplicadores): array
    {
        $unicos = [];
        foreach ($codigos as $codigo) {
            $unicos[(string)seguimientoJornalesNormalizarCodigo($codigo)] = true;
        }
        $lista = array_map('strval', array_keys($unicos));

        if (!$lista) {
            return ['estado' => 'sin_novedad', 'equivalente' => null, 'codigos' => []];
        }

        $hayTrabajo = false;
        foreach ($lista as $codigo) {
            if (seguimientoJornalesEsCodigoComputable($codigo)) {
                $hayTrabajo = true;
                break;
            }
        }
        if (!$hayTrabajo) {
            return ['estado' => 'no_computable', 'equivalente' => null, 'codigos' => $lista];
        }
        if (count($lista) > 1) {
            return ['estado' => 'conflicto', 'equivalente' => null, 'codigos' => $lista];
        }

        $multiplicador = seguimientoJornalesMultiplicadorValido($multiplicadores[$lista[0]] ?? null);
        if ($multiplicador === null) {
            return ['estado' => 'multiplicador_invalido', 'equivalente' => null, 'codigos' => $lista];
        }

        return ['estado' => 'computable', 'equivalente' => $multiplicador, 'codigos' => $lista];
    }
}

if (!function_exists('seguimientoJornalesSegundos')) {
    // "HH:MM:SS" (o "HH:MM") => segundos desde las 00:00; null si no es una hora valida.
    function seguimientoJornalesSegundos($hora): ?int
    {
        if (!is_string($hora) || !preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', trim($hora), $m)) {
            return null;
        }
        $h = (int)$m[1];
        $min = (int)$m[2];
        $s = isset($m[3]) ? (int)$m[3] : 0;
        if ($h > 23 || $min > 59 || $s > 59) {
            return null;
        }

        return $h * 3600 + $min * 60 + $s;
    }
}

if (!function_exists('seguimientoJornalesNormalizarFichaje')) {
    /**
     * Fila de obras_asistencia => ['obra' => int, 'estado' => 'Entrada'|'Salida', 'seg' => int],
     * o ['invalido' => true] si le falta obra, estado u hora utilizable.
     */
    function seguimientoJornalesNormalizarFichaje(array $fila): array
    {
        $obra = isset($fila['obas_obra_id']) && $fila['obas_obra_id'] !== null ? (int)$fila['obas_obra_id'] : 0;
        $estado = (string)($fila['obas_estado'] ?? '');
        $seg = seguimientoJornalesSegundos($fila['obas_hora'] ?? null);

        if ($obra <= 0 || ($estado !== 'Entrada' && $estado !== 'Salida') || $seg === null) {
            return ['invalido' => true];
        }

        return ['obra' => $obra, 'estado' => $estado, 'seg' => $seg];
    }
}

if (!function_exists('seguimientoJornalesEmparejarObra')) {
    /**
     * D4. Empareja cronologicamente las marcas de UNA obra en UN dia (ya deduplicadas).
     * Orden: por hora; a igual hora la Entrada precede a la Salida (una Salida a la misma hora que su
     * Entrada es un intervalo de duracion nula, invalido).
     * Una entrada abierta se cierra con la siguiente salida; dos entradas seguidas son una secuencia ambigua.
     *
     * @param array $eventos lista de ['estado' => 'Entrada'|'Salida', 'seg' => int]
     */
    function seguimientoJornalesEmparejarObra(array $eventos): array
    {
        usort($eventos, static function (array $a, array $b): int {
            if ($a['seg'] !== $b['seg']) {
                return $a['seg'] <=> $b['seg'];
            }

            return ($a['estado'] === 'Entrada' ? 0 : 1) <=> ($b['estado'] === 'Entrada' ? 0 : 1);
        });

        $abierta = null;
        $intervalos = [];
        $invalidos = 0;
        $entradasSinSalida = 0;
        $salidasSinEntrada = 0;
        $ambiguo = false;
        $segundos = 0;

        foreach ($eventos as $evento) {
            if ($evento['estado'] === 'Entrada') {
                if ($abierta !== null) {
                    $ambiguo = true;
                    $entradasSinSalida++;
                }
                $abierta = $evento['seg'];
                continue;
            }

            if ($abierta === null) {
                $salidasSinEntrada++;
                continue;
            }

            $duracion = $evento['seg'] - $abierta;
            if ($duracion > 0) {
                $intervalos[] = [$abierta, $evento['seg']];
                $segundos += $duracion;
            } else {
                $invalidos++;
            }
            $abierta = null;
        }
        if ($abierta !== null) {
            $entradasSinSalida++;
        }

        return [
            'intervalos' => $intervalos,
            'segundos' => $segundos,
            'invalidos' => $invalidos,
            'entradas_sin_salida' => $entradasSinSalida,
            'salidas_sin_entrada' => $salidasSinEntrada,
            'ambiguo' => $ambiguo,
            'cruce' => false,
        ];
    }
}

if (!function_exists('seguimientoJornalesAnalizarFichajesDia')) {
    /**
     * Fichajes de un agente en una fecha: deduplica los exactamente repetidos (misma obra, estado y hora),
     * descarta el taller de las obras efectivas y empareja por obra. No modifica nada.
     *
     * @param int|null $tallerId obra del taller (D3); null si no esta resuelto
     */
    function seguimientoJornalesAnalizarFichajesDia(array $fichajes, ?int $tallerId): array
    {
        $vistos = [];
        $porObra = [];
        $total = 0;
        $duplicados = 0;
        $invalidos = 0;
        $taller = 0;

        foreach ($fichajes as $fichaje) {
            if (!empty($fichaje['invalido'])) {
                $invalidos++;
                continue;
            }
            $clave = $fichaje['obra'] . '|' . $fichaje['estado'] . '|' . $fichaje['seg'];
            if (isset($vistos[$clave])) {
                $duplicados++;
                continue;
            }
            $vistos[$clave] = true;
            $total++;

            if ($tallerId !== null && (int)$fichaje['obra'] === $tallerId) {
                $taller++;
                continue;
            }
            $porObra[(int)$fichaje['obra']][] = ['estado' => $fichaje['estado'], 'seg' => $fichaje['seg']];
        }

        $obras = [];
        foreach ($porObra as $idObra => $eventos) {
            $obras[(int)$idObra] = seguimientoJornalesEmparejarObra($eventos);
        }
        ksort($obras);

        return [
            'total' => $total,
            'taller' => $taller,
            'duplicados' => $duplicados,
            'invalidos_estructurales' => $invalidos,
            'obras' => $obras,
        ];
    }
}

if (!function_exists('seguimientoJornalesFechaAnterior')) {
    function seguimientoJornalesFechaAnterior(string $fecha): string
    {
        return (new DateTimeImmutable($fecha))->modify('-1 day')->format('Y-m-d');
    }
}

if (!function_exists('seguimientoJornalesDetectarCruces')) {
    /**
     * Posible cruce de medianoche: una obra con salida sin entrada un dia y entrada sin salida el dia anterior.
     * No se desarrolla un sistema de jornadas nocturnas: solo se marca para dejar la jornada pendiente con ese motivo.
     *
     * @param array $analisisPorFecha mapa fecha => analisis del dia (de un mismo agente); se modifica por referencia
     */
    function seguimientoJornalesDetectarCruces(array &$analisisPorFecha): void
    {
        foreach (array_keys($analisisPorFecha) as $fecha) {
            $anterior = seguimientoJornalesFechaAnterior((string)$fecha);
            if (!isset($analisisPorFecha[$anterior])) {
                continue;
            }
            foreach ($analisisPorFecha[$fecha]['obras'] as $idObra => $obraDia) {
                $obraAnterior = $analisisPorFecha[$anterior]['obras'][$idObra] ?? null;
                if ($obraDia['salidas_sin_entrada'] > 0 && $obraAnterior !== null && $obraAnterior['entradas_sin_salida'] > 0) {
                    $analisisPorFecha[$fecha]['obras'][$idObra]['cruce'] = true;
                    $analisisPorFecha[$anterior]['obras'][$idObra]['cruce'] = true;
                }
            }
        }
    }
}

if (!function_exists('seguimientoJornalesHaySuperposicion')) {
    // Superposicion estricta entre intervalos de obras DISTINTAS (tocarse en un extremo no superpone).
    function seguimientoJornalesHaySuperposicion(array $obras): bool
    {
        $lista = [];
        foreach ($obras as $idObra => $obra) {
            foreach ($obra['intervalos'] as $intervalo) {
                $lista[] = [(int)$idObra, $intervalo[0], $intervalo[1]];
            }
        }
        $cantidad = count($lista);
        for ($i = 0; $i < $cantidad; $i++) {
            for ($j = $i + 1; $j < $cantidad; $j++) {
                if ($lista[$i][0] !== $lista[$j][0] && $lista[$i][1] < $lista[$j][2] && $lista[$j][1] < $lista[$i][2]) {
                    return true;
                }
            }
        }

        return false;
    }
}

if (!function_exists('seguimientoJornalesDistribuir')) {
    /**
     * D4/9.5. Reparte el equivalente de la novedad proporcionalmente a los segundos de cada obra efectiva.
     * Las horas solo distribuyen el valor de la novedad; no se convierten a jornales.
     *
     * @param array $segundosPorObra mapa obra => segundos (>0)
     * @return array mapa obra => jornales (la suma es el equivalente, salvo error de coma flotante)
     */
    function seguimientoJornalesDistribuir(float $equivalente, array $segundosPorObra): array
    {
        $total = array_sum($segundosPorObra);
        $reparto = [];
        if ($total <= 0) {
            return $reparto;
        }
        foreach ($segundosPorObra as $idObra => $segundos) {
            $reparto[$idObra] = $equivalente * $segundos / $total;
        }

        return $reparto;
    }
}

if (!function_exists('seguimientoJornalesEvaluarPresencia')) {
    /**
     * D3/D4. Con las obras efectivas del dia (taller ya excluido), decide si la proporcion de $idObra
     * se puede determinar con certeza.
     *   - una sola obra efectiva: 100 % si hay evidencia inequivoca de entrada (un intervalo positivo
     *     o una Entrada sin salida). Una salida aislada o un intervalo de duracion nula no es evidencia.
     *   - varias obras efectivas: todas deben tener marcas completas, validas y sin superposicion entre
     *     obras; la proporcion es segundos de la obra / segundos de todas las efectivas.
     *
     * @return array ['ok' => bool, 'proporcion' => ?float, 'motivo' => ?string]
     */
    function seguimientoJornalesEvaluarPresencia(array $obras, int $idObra): array
    {
        $cantidad = count($obras);
        if ($cantidad === 1) {
            $obra = reset($obras);
            if ($obra['segundos'] > 0 || $obra['entradas_sin_salida'] > 0) {
                return ['ok' => true, 'proporcion' => 1.0, 'motivo' => null];
            }
            if (!empty($obra['cruce'])) {
                return ['ok' => false, 'proporcion' => null, 'motivo' => 'jornada_nocturna_no_resoluble'];
            }

            return [
                'ok' => false,
                'proporcion' => null,
                'motivo' => ($obra['invalidos'] > 0 && $obra['salidas_sin_entrada'] === 0)
                    ? 'fichajes_invalidos'
                    : 'fichajes_incompletos',
            ];
        }

        $incompleto = false;
        $invalido = false;
        $cruce = false;
        $segundosPorObra = [];
        foreach ($obras as $id => $obra) {
            if (!empty($obra['cruce'])) {
                $cruce = true;
            }
            if ($obra['ambiguo'] || $obra['entradas_sin_salida'] > 0 || $obra['salidas_sin_entrada'] > 0 || $obra['segundos'] <= 0) {
                $incompleto = true;
            } elseif ($obra['invalidos'] > 0) {
                $invalido = true;
            }
            $segundosPorObra[(int)$id] = $obra['segundos'];
        }

        if ($incompleto || $invalido) {
            if ($cruce && $incompleto) {
                return ['ok' => false, 'proporcion' => null, 'motivo' => 'jornada_nocturna_no_resoluble'];
            }

            return ['ok' => false, 'proporcion' => null, 'motivo' => $incompleto ? 'fichajes_incompletos' : 'fichajes_invalidos'];
        }
        if (seguimientoJornalesHaySuperposicion($obras)) {
            return ['ok' => false, 'proporcion' => null, 'motivo' => 'superposicion'];
        }

        $total = array_sum($segundosPorObra);

        return ['ok' => true, 'proporcion' => $segundosPorObra[$idObra] / $total, 'motivo' => null];
    }
}

if (!function_exists('seguimientoJornalesClasificarJornada')) {
    /**
     * Clasificacion principal (una sola, reproducible) de un agente-fecha respecto de la obra del Seguimiento.
     * Acciones: omitir (no es consumo ni pendiente del Seguimiento), imputar, pendiente.
     * Precedencia de motivos: problemas de la novedad (conflicto, multiplicador) > presencia/fichajes.
     * La doble imputacion entre Seguimientos (D7) la resuelve el orquestador, que conoce los otros Seguimientos.
     *
     * @return array ['accion', 'motivo', 'equivalente', 'proporcion', 'indeterminado']
     */
    function seguimientoJornalesClasificarJornada(array $novedad, array $analisis, int $idObra): array
    {
        $estadoNovedad = (string)($novedad['estado'] ?? 'sin_novedad');
        $omitir = ['accion' => 'omitir', 'motivo' => null, 'equivalente' => null, 'proporcion' => null, 'indeterminado' => false];
        if ($estadoNovedad === 'sin_novedad' || $estadoNovedad === 'no_computable') {
            return $omitir;
        }

        // 1) Relevancia: la jornada solo atañe al Seguimiento si hay presencia en su obra o si la ubicacion es desconocida.
        $motivoPresencia = null;
        $proporcion = null;
        if ($analisis['invalidos_estructurales'] > 0) {
            $motivoPresencia = 'fichajes_invalidos';
        } elseif ($analisis['total'] === 0) {
            $motivoPresencia = 'sin_aeo';
        } elseif (!$analisis['obras']) {
            $motivoPresencia = 'solo_taller';
        } elseif (!isset($analisis['obras'][$idObra])) {
            return $omitir; // trabajo valido exclusivamente en otra obra
        } else {
            $presencia = seguimientoJornalesEvaluarPresencia($analisis['obras'], $idObra);
            if ($presencia['ok']) {
                $proporcion = $presencia['proporcion'];
            } else {
                $motivoPresencia = $presencia['motivo'];
            }
        }

        $equivalente = $estadoNovedad === 'computable' ? (float)$novedad['equivalente'] : null;

        // 2) Clasificacion principal.
        if ($estadoNovedad === 'conflicto') {
            return ['accion' => 'pendiente', 'motivo' => 'conflicto_novedades', 'equivalente' => null, 'proporcion' => $proporcion, 'indeterminado' => true];
        }
        if ($estadoNovedad === 'multiplicador_invalido') {
            return ['accion' => 'pendiente', 'motivo' => 'multiplicador_inconsistente', 'equivalente' => null, 'proporcion' => $proporcion, 'indeterminado' => true];
        }
        if ($motivoPresencia !== null) {
            return ['accion' => 'pendiente', 'motivo' => $motivoPresencia, 'equivalente' => $equivalente, 'proporcion' => null, 'indeterminado' => false];
        }

        return ['accion' => 'imputar', 'motivo' => null, 'equivalente' => $equivalente, 'proporcion' => $proporcion, 'indeterminado' => false];
    }
}

if (!function_exists('seguimientoJornalesResolverPeriodo')) {
    /**
     * D1/D2. Periodo de contabilizacion inclusivo. Inicio = primera OC historica (null => sin OC);
     * fin = fecha de finalizacion informada o, si no hay, la fecha actual.
     *
     * @return array ['ok' => bool, 'estado' => ?string, 'inicio' => ?string, 'fin' => ?string, 'fin_informada' => bool]
     */
    function seguimientoJornalesResolverPeriodo(?string $inicio, ?string $fechaFinalizacion, string $hoy): array
    {
        $finInformada = $fechaFinalizacion !== null && $fechaFinalizacion !== '';
        $fin = $finInformada ? $fechaFinalizacion : $hoy;

        if ($inicio === null || $inicio === '') {
            return ['ok' => false, 'estado' => 'sin_oc', 'inicio' => null, 'fin' => $fin, 'fin_informada' => $finInformada];
        }
        if ($fin < $inicio) {
            return ['ok' => false, 'estado' => 'periodo_invalido', 'inicio' => $inicio, 'fin' => $fin, 'fin_informada' => $finInformada];
        }

        return ['ok' => true, 'estado' => null, 'inicio' => $inicio, 'fin' => $fin, 'fin_informada' => $finInformada];
    }
}

if (!function_exists('seguimientoJornalesValidarFechaFinalizacion')) {
    /**
     * D2 / 7.4. Valida la fecha de finalizacion a persistir. SOLO la cadena vacia significa borrar (vuelve al
     * calculo hasta hoy): ni null, ni espacios, ni valores no textuales se interpretan como borrado.
     * Debe ser una fecha real YYYY-MM-DD, no anterior al inicio (D1) y no posterior al dia actual.
     *
     * @return array ['ok' => bool, 'status' => int, 'msg' => string, 'fecha' => ?string]
     */
    function seguimientoJornalesValidarFechaFinalizacion($fecha, ?string $inicio, string $hoy): array
    {
        if ($fecha === '') {
            return ['ok' => true, 'status' => 200, 'msg' => '', 'fecha' => null];
        }
        // El formato exacto lo garantiza createFromFormat + ida y vuelta (no se recortan espacios).
        if (!is_string($fecha)) {
            return ['ok' => false, 'status' => 422, 'msg' => 'La fecha de finalizacion no es valida.', 'fecha' => null];
        }

        $objeto = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        $errores = DateTimeImmutable::getLastErrors();
        if (
            $objeto === false
            || ($errores && ($errores['warning_count'] > 0 || $errores['error_count'] > 0))
            || $objeto->format('Y-m-d') !== $fecha
        ) {
            return ['ok' => false, 'status' => 422, 'msg' => 'La fecha de finalizacion no es valida.', 'fecha' => null];
        }
        if ($inicio === null || $inicio === '') {
            return ['ok' => false, 'status' => 409, 'msg' => 'El seguimiento no tiene una Orden de compra historica que defina su inicio.', 'fecha' => null];
        }
        if ($fecha < $inicio) {
            return ['ok' => false, 'status' => 422, 'msg' => 'La fecha de finalizacion no puede ser anterior al inicio del seguimiento.', 'fecha' => null];
        }
        if ($fecha > $hoy) {
            return ['ok' => false, 'status' => 422, 'msg' => 'La fecha de finalizacion no puede ser posterior a la fecha actual.', 'fecha' => null];
        }

        return ['ok' => true, 'status' => 200, 'msg' => '', 'fecha' => $fecha];
    }
}

if (!function_exists('seguimientoJornalesImputar')) {
    /**
     * Orquestacion pura (sin BD) del calculo sobre datos ya leidos.
     *
     * @param array $e [
     *   'id_previsita' => int, 'id_obra' => int, 'taller_id' => ?int,
     *   'agentes'      => [ ['id_usuario' => int, 'nombre' => string], ... ],
     *   'inicio' => 'Y-m-d', 'fin' => 'Y-m-d',
     *   'novedades'    => [id_usuario => [fecha => [codigos...]]],
     *   'fichajes'     => [id_usuario => [fecha => [fichajes normalizados...]]],
     *   'multiplicadores' => [CODIGO => paga],
     *   'otros'        => [ ['id_previsita' => int, 'inicio' => 'Y-m-d', 'fin' => 'Y-m-d', 'agentes' => [id_usuario => true]], ... ]
     * ]  (otros = demas Seguimientos con la MISMA obra, para detectar doble imputacion D7)
     */
    function seguimientoJornalesImputar(array $e): array
    {
        $idObra = (int)$e['id_obra'];
        $tallerId = $e['taller_id'] ?? null;
        $totalRaw = 0.0;
        $agentes = [];
        $pendientes = [];
        foreach (seguimientoJornalesMotivosPendiente() as $motivo) {
            $pendientes[$motivo] = ['motivo' => $motivo, 'jornadas' => 0, 'jornales' => 0.0, 'jornadas_indeterminadas' => 0, 'seguimientos' => []];
        }
        $conteos = ['novedades' => 0, 'fichajes' => 0, 'jornadas_computables' => 0];

        foreach ($e['agentes'] as $agente) {
            $idAgente = (int)$agente['id_usuario'];
            $agentes[$idAgente] = [
                'id_usuario' => $idAgente,
                'nombre' => (string)$agente['nombre'],
                'utilizados_raw' => 0.0,
                'jornadas_imputadas' => 0,
                'pendientes_cuantificables' => ['jornadas' => 0, 'jornales_raw' => 0.0],
                'jornadas_indeterminadas' => 0,
            ];

            $fichajesAgente = $e['fichajes'][$idAgente] ?? [];
            foreach ($fichajesAgente as $lista) {
                $conteos['fichajes'] += count($lista);
            }

            $analisisPorFecha = [];
            foreach ($fichajesAgente as $fecha => $lista) {
                $analisisPorFecha[(string)$fecha] = seguimientoJornalesAnalizarFichajesDia($lista, $tallerId);
            }
            seguimientoJornalesDetectarCruces($analisisPorFecha);
            $analisisVacio = seguimientoJornalesAnalizarFichajesDia([], $tallerId);

            $novedadesAgente = $e['novedades'][$idAgente] ?? [];
            ksort($novedadesAgente);
            foreach ($novedadesAgente as $fecha => $codigos) {
                $fecha = (string)$fecha;
                if ($fecha < $e['inicio'] || $fecha > $e['fin']) {
                    continue;
                }
                $conteos['novedades'] += count($codigos);

                $novedad = seguimientoJornalesResolverNovedadDia($codigos, $e['multiplicadores']);
                $res = seguimientoJornalesClasificarJornada($novedad, $analisisPorFecha[$fecha] ?? $analisisVacio, $idObra);
                if ($res['accion'] === 'omitir') {
                    continue;
                }
                $conteos['jornadas_computables']++;

                $motivo = $res['motivo'];
                $jornales = null;
                $seguimientosConflicto = [];

                if ($res['accion'] === 'imputar') {
                    $jornales = (float)$res['equivalente'] * (float)$res['proporcion'];

                    // D7: otro Seguimiento con la misma obra, el mismo agente y la misma fecha en su periodo.
                    foreach ($e['otros'] ?? [] as $otro) {
                        if (isset($otro['agentes'][$idAgente]) && $fecha >= $otro['inicio'] && $fecha <= $otro['fin']) {
                            $seguimientosConflicto[] = (int)$otro['id_previsita'];
                        }
                    }
                    if ($seguimientosConflicto) {
                        $motivo = 'conflicto_entre_seguimientos';
                    }
                } elseif (!$res['indeterminado'] && $res['equivalente'] !== null) {
                    $jornales = (float)$res['equivalente'];
                }

                if ($res['accion'] === 'imputar' && !$seguimientosConflicto) {
                    $totalRaw += $jornales;
                    $agentes[$idAgente]['utilizados_raw'] += $jornales;
                    $agentes[$idAgente]['jornadas_imputadas']++;
                    continue;
                }

                $pendientes[$motivo]['jornadas']++;
                foreach ($seguimientosConflicto as $idOtro) {
                    $pendientes[$motivo]['seguimientos'][$idOtro] = true;
                }
                if ($res['indeterminado'] || $jornales === null) {
                    $pendientes[$motivo]['jornadas_indeterminadas']++;
                    $agentes[$idAgente]['jornadas_indeterminadas']++;
                } else {
                    $pendientes[$motivo]['jornales'] += $jornales;
                    $agentes[$idAgente]['pendientes_cuantificables']['jornadas']++;
                    $agentes[$idAgente]['pendientes_cuantificables']['jornales_raw'] += $jornales;
                }
            }
        }

        return [
            'utilizados_raw' => $totalRaw,
            'agentes' => array_values($agentes),
            'pendientes' => array_values($pendientes),
            'conteos' => $conteos,
        ];
    }
}

// ---------------------------------------------------------------------------------------------
// 2. LECTURA DE DATOS Y ADAPTACION DE LA RESPUESTA (constante de consultas, sin N+1, solo SELECT)
// ---------------------------------------------------------------------------------------------

if (!function_exists('seguimientoJornalesRedondear')) {
    // Cantidades finales a 4 decimales (misma precision que dashboardSeguimientoRedondearCantidad del Panel).
    function seguimientoJornalesRedondear($valor): float
    {
        return round((float)$valor, 4);
    }
}

if (!function_exists('seguimientoJornalesMenorAlMinimo')) {
    // Cantidad positiva real que a 4 decimales se veria como cero (el Panel la muestra como "< 0,0001").
    function seguimientoJornalesMenorAlMinimo(float $valor): bool
    {
        return $valor > 1e-9 && seguimientoJornalesRedondear($valor) == 0.0;
    }
}

if (!function_exists('seguimientoJornalesPlaceholders')) {
    function seguimientoJornalesPlaceholders(int $cantidad): string
    {
        return implode(',', array_fill(0, $cantidad, '?'));
    }
}

if (!function_exists('seguimientoJornalesFechaInicioEnConexion')) {
    /**
     * D1. Fecha calendario del menor created_at de TODAS las OC del Seguimiento (anuladas, observadas o
     * reemplazadas incluidas). Reemplazar la OC o cambiar de version presupuestaria no desplaza el inicio.
     */
    function seguimientoJornalesFechaInicioEnConexion(mysqli $db, int $idPrevisita): ?string
    {
        $fila = seguimientoAgentesEjecutarFilas(
            $db,
            'SELECT DATE(MIN(created_at)) AS inicio FROM ordenes_compra WHERE id_previsita = ?',
            'i',
            [$idPrevisita]
        )[0] ?? null;
        $inicio = $fila['inicio'] ?? null;

        return ($inicio !== null && $inicio !== '') ? (string)$inicio : null;
    }
}

if (!function_exists('seguimientoJornalesResolverTallerEnConexion')) {
    /**
     * D3. UNICO punto que identifica la obra del taller. Orden de resolucion:
     *   1) constante SEGUIMIENTO_JORNALES_TALLER_OBRA_ID (configuracion explicita del entorno), si esta definida;
     *   2) obra no eliminada cuyo nombre sea exactamente el del taller; solo si es unica.
     * El ID no se asume igual entre entornos. Sin resolucion unica => id null (el calculo no se informa).
     *
     * @return array ['id' => ?int, 'origen' => 'configuracion'|'nombre'|null]
     */
    function seguimientoJornalesResolverTallerEnConexion(mysqli $db): array
    {
        if (defined('SEGUIMIENTO_JORNALES_TALLER_OBRA_ID')) {
            $id = (int)constant('SEGUIMIENTO_JORNALES_TALLER_OBRA_ID');

            return $id > 0 ? ['id' => $id, 'origen' => 'configuracion'] : ['id' => null, 'origen' => null];
        }

        $filas = seguimientoAgentesEjecutarFilas(
            $db,
            "
            SELECT obra_id
            FROM obras
            WHERE TRIM(obra_nombre) = ?
              AND (obra_log_accion IS NULL OR obra_log_accion <> 'delete')
            ",
            's',
            [seguimientoJornalesNombreTaller()]
        );

        return count($filas) === 1 ? ['id' => (int)$filas[0]['obra_id'], 'origen' => 'nombre'] : ['id' => null, 'origen' => null];
    }
}

if (!function_exists('seguimientoJornalesRespuestaBase')) {
    function seguimientoJornalesRespuestaBase(string $estado, string $mensaje = ''): array
    {
        return [
            'estado' => $estado,
            'disponible' => $estado === 'disponible',
            'mensaje' => $mensaje,
            'periodo' => ['inicio' => null, 'fin' => null, 'fin_informada' => false],
            'obra' => null,
            'utilizados' => null,
            'utilizados_exactos' => null, // uso interno: el Panel calcula con el y lo quita antes de responder
            'agentes' => [],
            'pendientes' => [],
            'seguimientos_en_conflicto' => [],
            'registros' => ['novedades' => 0, 'fichajes' => 0],
        ];
    }
}

if (!function_exists('seguimientoJornalesMensajeEstado')) {
    function seguimientoJornalesMensajeEstado(string $estado): string
    {
        $mensajes = [
            'migracion_pendiente' => 'Falta ejecutar la migracion que agrega la fecha de finalizacion.',
            'sin_presupuesto' => 'El seguimiento no tiene presupuesto vigente.',
            'sin_obra' => 'El seguimiento no tiene una obra asignada.',
            'sin_agentes' => 'El seguimiento no tiene agentes asignados.',
            'sin_oc' => 'El seguimiento no tiene una Orden de compra historica que defina su inicio.',
            'periodo_invalido' => 'El periodo de contabilizacion es invalido (la finalizacion es anterior al inicio).',
            'obra_taller' => 'La obra asignada es el taller: el taller no se computa como obra efectiva.',
            'taller_no_configurado' => 'No se pudo identificar la obra del taller en este entorno.',
            'sin_registros' => 'No hay novedades ni fichajes de los agentes asignados en el periodo.',
            'error' => 'No se pudo calcular los jornales utilizados.',
        ];

        return $mensajes[$estado] ?? '';
    }
}

if (!function_exists('seguimientoJornalesNoDisponible')) {
    // Respuesta de calculo no disponible: estado explicito, sin utilizados (nunca un cero).
    function seguimientoJornalesNoDisponible(string $estado, array $parcial = []): array
    {
        return array_merge(seguimientoJornalesRespuestaBase($estado), $parcial, [
            'estado' => $estado,
            'disponible' => false,
            'mensaje' => seguimientoJornalesMensajeEstado($estado),
        ]);
    }
}

if (!function_exists('seguimientoJornalesCalcularPeriodoEnConexion')) {
    /**
     * Lee novedades, fichajes y Seguimientos relacionados para una asignacion y un periodo ya resueltos, e imputa.
     * Separada de la lectura de asignaciones para poder validar el calculo con datos reales sin crear asignaciones.
     * Constante de consultas (multiplicadores, novedades, fichajes, otros Seguimientos), todas SELECT.
     *
     * @param array $obra    ['id_obra' => int, 'nombre' => string]
     * @param array $agentes lista de ['id_usuario' => int, 'nombre' => string]
     * @param array $periodo resultado ok de seguimientoJornalesResolverPeriodo()
     */
    function seguimientoJornalesCalcularPeriodoEnConexion(mysqli $db, int $idPrevisita, array $obra, array $agentes, array $periodo, int $tallerId, ?string $hoy = null): array
    {
        $hoy = $hoy ?: date('Y-m-d');
        $respuesta = seguimientoJornalesRespuestaBase('error', seguimientoJornalesMensajeEstado('error'));
        $idObra = (int)$obra['id_obra'];
        $parcial = [
            'obra' => $obra,
            'periodo' => ['inicio' => $periodo['inicio'], 'fin' => $periodo['fin'], 'fin_informada' => $periodo['fin_informada']],
        ];

        // Multiplicadores vigentes (paga) por codigo normalizado: sin JOIN con las novedades (evita multiplicar filas).
        $multiplicadores = [];
        foreach (seguimientoAgentesEjecutarFilas($db, 'SELECT codigo, paga FROM novedad_codigos_2') as $fila) {
            $multiplicadores[seguimientoJornalesNormalizarCodigo($fila['codigo'])] = $fila['paga'];
        }

        $idsAgentes = array_column($agentes, 'id_usuario');
        $marcas = seguimientoJornalesPlaceholders(count($idsAgentes));
        $tiposIds = str_repeat('i', count($idsAgentes));

        // Todas las novedades del periodo (tambien las no laborales: hacen falta para detectar contradicciones).
        $novedades = [];
        $filasNovedades = seguimientoAgentesEjecutarFilas(
            $db,
            "
            SELECT id_usuario, DATE_FORMAT(fecha, '%Y-%m-%d') AS fecha, novedad_codigo
            FROM novedades_personal_2
            WHERE id_usuario IN ($marcas) AND fecha BETWEEN ? AND ?
            ",
            $tiposIds . 'ss',
            array_merge($idsAgentes, [$periodo['inicio'], $periodo['fin']])
        );
        foreach ($filasNovedades as $fila) {
            $novedades[(int)$fila['id_usuario']][(string)$fila['fecha']][] = (string)$fila['novedad_codigo'];
        }

        // Todos los fichajes validos de esos agentes (sin filtrar por obra), desde un dia antes para detectar cruces.
        $fichajes = [];
        $filasFichajes = seguimientoAgentesEjecutarFilas(
            $db,
            "
            SELECT obas_id_usuario, obas_obra_id, DATE_FORMAT(obas_fecha, '%Y-%m-%d') AS obas_fecha, obas_hora, obas_estado
            FROM obras_asistencia
            WHERE obas_id_usuario IN ($marcas)
              AND obas_fecha BETWEEN ? AND ?
              AND (obas_log_accion IS NULL OR obas_log_accion <> 'delete')
            ",
            $tiposIds . 'ss',
            array_merge($idsAgentes, [seguimientoJornalesFechaAnterior($periodo['inicio']), $periodo['fin']])
        );
        foreach ($filasFichajes as $fila) {
            $fichajes[(int)$fila['obas_id_usuario']][(string)$fila['obas_fecha']][] = seguimientoJornalesNormalizarFichaje($fila);
        }

        // D7: otros Seguimientos (no eliminados) con la misma obra y agentes en comun, con su periodo D1/D2.
        $otros = [];
        $filasOtros = seguimientoAgentesEjecutarFilas(
            $db,
            "
            SELECT so.id_previsita, so.fecha_finalizacion, sa.id_usuario, oc.inicio
            FROM seguimiento_obras so
            INNER JOIN seguimiento_agentes sa ON sa.id_previsita = so.id_previsita
            INNER JOIN (
                SELECT id_previsita, DATE(MIN(created_at)) AS inicio
                FROM ordenes_compra
                GROUP BY id_previsita
            ) oc ON oc.id_previsita = so.id_previsita
            INNER JOIN previsitas p ON p.id_previsita = so.id_previsita
            WHERE so.id_obra = ?
              AND so.id_previsita <> ?
              AND UPPER(TRIM(p.estado_visita)) <> 'ELIMINADA'
              AND sa.id_usuario IN ($marcas)
            ",
            'ii' . $tiposIds,
            array_merge([$idObra, $idPrevisita], $idsAgentes)
        );
        foreach ($filasOtros as $fila) {
            $otroPeriodo = seguimientoJornalesResolverPeriodo(
                (string)$fila['inicio'],
                $fila['fecha_finalizacion'] !== null ? (string)$fila['fecha_finalizacion'] : null,
                $hoy
            );
            if (!$otroPeriodo['ok']) {
                continue;
            }
            $idOtro = (int)$fila['id_previsita'];
            if (!isset($otros[$idOtro])) {
                $otros[$idOtro] = ['id_previsita' => $idOtro, 'inicio' => $otroPeriodo['inicio'], 'fin' => $otroPeriodo['fin'], 'agentes' => []];
            }
            $otros[$idOtro]['agentes'][(int)$fila['id_usuario']] = true;
        }

        $resultado = seguimientoJornalesImputar([
            'id_previsita' => $idPrevisita,
            'id_obra' => $idObra,
            'taller_id' => $tallerId,
            'agentes' => $agentes,
            'inicio' => $periodo['inicio'],
            'fin' => $periodo['fin'],
            'novedades' => $novedades,
            'fichajes' => $fichajes,
            'multiplicadores' => $multiplicadores,
            'otros' => array_values($otros),
        ]);

        // Fichajes del periodo (sin el dia previo agregado solo para detectar cruces).
        $fichajesEnPeriodo = 0;
        foreach ($fichajes as $porFecha) {
            foreach ($porFecha as $fecha => $lista) {
                if ($fecha >= $periodo['inicio']) {
                    $fichajesEnPeriodo += count($lista);
                }
            }
        }
        $totalNovedadesPeriodo = 0;
        foreach ($novedades as $porFecha) {
            foreach ($porFecha as $lista) {
                $totalNovedadesPeriodo += count($lista);
            }
        }
        $registros = ['novedades' => $totalNovedadesPeriodo, 'fichajes' => $fichajesEnPeriodo];

        if ($registros['novedades'] === 0 && $registros['fichajes'] === 0) {
            return seguimientoJornalesNoDisponible('sin_registros', $parcial + ['registros' => $registros]);
        }

        $agentesSalida = [];
        foreach ($resultado['agentes'] as $agente) {
            $agentesSalida[] = [
                'id_usuario' => $agente['id_usuario'],
                'nombre' => $agente['nombre'],
                'utilizados' => seguimientoJornalesRedondear($agente['utilizados_raw']),
                'utilizados_menor_al_minimo' => seguimientoJornalesMenorAlMinimo($agente['utilizados_raw']),
                'jornadas_imputadas' => $agente['jornadas_imputadas'],
                'pendientes_cuantificables' => [
                    'jornadas' => $agente['pendientes_cuantificables']['jornadas'],
                    'jornales' => seguimientoJornalesRedondear($agente['pendientes_cuantificables']['jornales_raw']),
                ],
                'jornadas_indeterminadas' => $agente['jornadas_indeterminadas'],
            ];
        }

        $pendientes = [];
        $seguimientosConflicto = [];
        foreach ($resultado['pendientes'] as $pendiente) {
            if ($pendiente['jornadas'] === 0) {
                continue;
            }
            $ids = array_keys($pendiente['seguimientos']);
            sort($ids);
            $seguimientosConflicto = array_merge($seguimientosConflicto, $ids);
            $pendientes[] = [
                'motivo' => $pendiente['motivo'],
                'jornadas' => $pendiente['jornadas'],
                'jornales_cuantificables' => seguimientoJornalesRedondear($pendiente['jornales']),
                'jornadas_indeterminadas' => $pendiente['jornadas_indeterminadas'],
                'seguimientos' => $ids,
            ];
        }
        $seguimientosConflicto = array_values(array_unique($seguimientosConflicto));
        sort($seguimientosConflicto);

        return array_merge($respuesta, $parcial, [
            'estado' => 'disponible',
            'disponible' => true,
            'mensaje' => '',
            'utilizados' => seguimientoJornalesRedondear($resultado['utilizados_raw']),
            'utilizados_exactos' => (float)$resultado['utilizados_raw'],
            'agentes' => $agentesSalida,
            'pendientes' => $pendientes,
            'seguimientos_en_conflicto' => $seguimientosConflicto,
            'registros' => $registros,
        ]);
    }
}

if (!function_exists('seguimientoJornalesCalcularEnConexion')) {
    /**
     * Calcula los jornales utilizados del Seguimiento. SOLO SELECT. Ante un fallo devuelve estado 'error'
     * (nunca un cero) para que el Panel no confunda "no disponible" con "consumo cero".
     */
    function seguimientoJornalesCalcularEnConexion(mysqli $db, int $idPrevisita, ?string $hoy = null): array
    {
        $hoy = $hoy ?: date('Y-m-d');
        $respuesta = seguimientoJornalesRespuestaBase('error', seguimientoJornalesMensajeEstado('error'));

        try {
            if (
                !tabla_existe($db, 'seguimiento_obras')
                || !tabla_existe($db, 'seguimiento_agentes')
                || !columna_existe($db, 'seguimiento_obras', 'fecha_finalizacion')
            ) {
                return seguimientoJornalesNoDisponible('migracion_pendiente');
            }

            // Asignaciones vigentes (D8): una consulta para la obra (con su fecha de finalizacion) y otra para los agentes.
            $filaObra = seguimientoAgentesEjecutarFilas(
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
            if (!$filaObra) {
                return seguimientoJornalesNoDisponible('sin_obra');
            }
            $idObra = (int)$filaObra['id_obra'];
            $nombreObra = trim((string)($filaObra['obra_nombre'] ?? ''));
            $obra = ['id_obra' => $idObra, 'nombre' => $nombreObra !== '' ? $nombreObra : 'Obra #' . $idObra];

            $filasAgentes = seguimientoAgentesEjecutarFilas(
                $db,
                "
                SELECT sa.id_usuario, u.apellidos, u.nombres
                FROM seguimiento_agentes sa
                LEFT JOIN usuarios u ON u.id_usuario = sa.id_usuario
                WHERE sa.id_previsita = ?
                ORDER BY (u.apellidos IS NULL) ASC, u.apellidos ASC, u.nombres ASC, sa.id_usuario ASC
                ",
                'i',
                [$idPrevisita]
            );
            if (!$filasAgentes) {
                return seguimientoJornalesNoDisponible('sin_agentes', ['obra' => $obra]);
            }
            $agentes = [];
            foreach ($filasAgentes as $fila) {
                $idUsuario = (int)$fila['id_usuario'];
                $agentes[] = ['id_usuario' => $idUsuario, 'nombre' => seguimientoAgentesNombre($fila, $idUsuario)];
            }

            $fechaFinalizacion = $filaObra['fecha_finalizacion'] !== null ? (string)$filaObra['fecha_finalizacion'] : null;
            $periodo = seguimientoJornalesResolverPeriodo(
                seguimientoJornalesFechaInicioEnConexion($db, $idPrevisita),
                $fechaFinalizacion,
                $hoy
            );
            $parcial = [
                'obra' => $obra,
                'periodo' => ['inicio' => $periodo['inicio'], 'fin' => $periodo['fin'], 'fin_informada' => $periodo['fin_informada']],
            ];
            if (!$periodo['ok']) {
                return seguimientoJornalesNoDisponible((string)$periodo['estado'], $parcial);
            }

            $taller = seguimientoJornalesResolverTallerEnConexion($db);
            if ($taller['id'] === null) {
                return seguimientoJornalesNoDisponible('taller_no_configurado', $parcial);
            }
            if ($taller['id'] === $idObra) {
                return seguimientoJornalesNoDisponible('obra_taller', $parcial);
            }

            return seguimientoJornalesCalcularPeriodoEnConexion($db, $idPrevisita, $obra, $agentes, $periodo, (int)$taller['id'], $hoy);
        } catch (Throwable $e) {
            error_log('seguimientoJornalesCalcularEnConexion: ' . $e->getMessage());

            return $respuesta;
        }
    }
}
