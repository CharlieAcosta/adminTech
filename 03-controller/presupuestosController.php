<?php  
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include_once '../06-funciones_php/funciones.php'; //conecta a la base de datos
include_once '../04-modelo/presupuestosModel.php'; //conecta a la base de datos
include_once '../04-modelo/presupuestoIntervencionesModel.php';
include_once '../04-modelo/presupuestoComercialLockModel.php';
include_once '../04-modelo/ordenCompraWorkflowModel.php';
include_once '../04-modelo/seguimientoAgentesModel.php';
include_once '../04-modelo/seguimientoObraModel.php';
include_once '../04-modelo/pedidoMaterialesAutorizacionesModel.php';
//////// function poblarDatableAll(columnas de la base, php o ajax, filtro){  

if (!function_exists('escapeHtmlSeguimientoListado')) {
    function escapeHtmlSeguimientoListado($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('construirBadgeEstadoSeguimientoListado')) {
    function construirBadgeEstadoSeguimientoListado(string $label, string $badgeClass): string
    {
        return '<span class="badge badge-pill estado-chip ' . escapeHtmlSeguimientoListado($badgeClass) . '">'
            . escapeHtmlSeguimientoListado($label)
            . '</span>';
    }
}

if (!function_exists('construirBadgeOrdenCompraSeguimientoListado')) {
    function construirBadgeOrdenCompraSeguimientoListado(array $estadoOrdenCompra, ?string $perfil = null): string
    {
        $estado = (string)($estadoOrdenCompra['estado'] ?? 'no_habilitada');
        $label = (string)($estadoOrdenCompra['estado_label'] ?? etiquetaEstadoOrdenCompra($estado));
        $numeroOc = trim((string)($estadoOrdenCompra['numero_oc'] ?? ''));
        $badgeClass = (string)($estadoOrdenCompra['badge_class'] ?? badgeClassEstadoOrdenCompra($estado));
        $lineaPrincipal = $numeroOc !== '' ? ('OC ' . $numeroOc) : 'OC';
        $habilitada = !empty($estadoOrdenCompra['habilitada']);
        $puedeEditar = perfilPuedeEditarOrdenCompra($perfil);
        $soloLectura = perfilSoloPuedeVerOrdenCompra($perfil);

        if ($estado === 'no_habilitada') {
            return '<span class="text-muted small" data-oc-estado="no_habilitada">No habilitada</span>';
        }

        if ($estado === 'pendiente' && $numeroOc === '') {
            return '<span class="badge estado-chip ' . escapeHtmlSeguimientoListado($badgeClass) . ' d-inline-flex flex-column align-items-center oc-estado-badge"'
                . ' data-oc-estado="' . escapeHtmlSeguimientoListado($estado) . '"'
                . ' data-oc-habilitada="' . ($habilitada ? '1' : '0') . '"'
                . ' data-oc-puede-editar="' . ($puedeEditar ? '1' : '0') . '"'
                . ' data-oc-solo-lectura="' . ($soloLectura ? '1' : '0') . '">'
                . '<span>OC</span>'
                . '<span>' . escapeHtmlSeguimientoListado($label) . '</span>'
                . '</span>';
        }

        return '<span class="badge estado-chip ' . escapeHtmlSeguimientoListado($badgeClass) . ' d-inline-flex flex-column align-items-center oc-estado-badge"'
            . ' data-oc-estado="' . escapeHtmlSeguimientoListado($estado) . '"'
            . ' data-oc-habilitada="' . ($habilitada ? '1' : '0') . '"'
            . ' data-oc-puede-editar="' . ($puedeEditar ? '1' : '0') . '"'
            . ' data-oc-solo-lectura="' . ($soloLectura ? '1' : '0') . '">'
            . '<span>' . escapeHtmlSeguimientoListado($lineaPrincipal) . '</span>'
            . '<span>' . escapeHtmlSeguimientoListado($label) . '</span>'
            . '</span>';
    }
}

if (!function_exists('resolverBadgeEstadoVisitaSeguimientoListado')) {
    function resolverBadgeEstadoVisitaSeguimientoListado(?string $estado): array
    {
        $normalizado = strtoupper(trim((string)$estado));
        $label = trim((string)$estado);
        $textClass = 'text-secondary';
        $badgeClass = 'badge-secondary';

        switch ($normalizado) {
            case 'PROGRAMADA':
                $label = 'Programada';
                $textClass = 'text-info';
                $badgeClass = 'badge-info';
                break;
            case 'EJECUTADA':
                $label = 'Ejecutada';
                $textClass = 'text-success';
                $badgeClass = 'badge-success';
                break;
            case 'CANCELADA':
                $label = 'Cancelada';
                $textClass = 'text-secondary';
                $badgeClass = 'badge-secondary';
                break;
            case 'REPROGRAMADA':
                $label = 'Reprogramada';
                $textClass = 'text-primary';
                $badgeClass = 'badge-primary';
                break;
            case 'VENCIDA':
                $label = 'Vencida';
                $textClass = 'text-danger';
                $badgeClass = 'badge-danger';
                break;
        }

        return [
            'normalizado' => $normalizado,
            'label' => $label,
            'text_class' => $textClass,
            'badge_class' => $badgeClass,
            'html' => $label !== '' ? construirBadgeEstadoSeguimientoListado($label, $badgeClass) : ''
        ];
    }
}

if (!function_exists('resolverBadgeEstadoPresupuestoSeguimientoListado')) {
    function resolverBadgeEstadoPresupuestoSeguimientoListado(?string $estado): array
    {
        $normalizado = strtoupper(trim((string)$estado));
        if ($normalizado === 'IMPRESO') {
            $normalizado = 'EMITIDO';
        }

        if ($normalizado === '') {
            return [
                'normalizado' => '',
                'label' => '',
                'badge_class' => 'badge-secondary',
                'html' => ''
            ];
        }

        $label = trim((string)$estado);
        $badgeClass = 'badge-secondary';

        switch ($normalizado) {
            case 'BORRADOR':
                $label = 'Borrador';
                $badgeClass = 'badge-secondary';
                break;
            case 'EMITIDO':
                $label = 'Emitido';
                $badgeClass = 'badge-info';
                break;
            case 'ENVIADO':
                $label = 'Enviado';
                $badgeClass = 'badge-primary';
                break;
            case 'RECIBIDO':
                $label = 'Recibido';
                $badgeClass = 'badge-success';
                break;
            case 'RESOLICITADO':
                $label = 'Resolicitado';
                $badgeClass = 'badge-warning';
                break;
            case 'APROBADO':
                $label = 'Aprobado';
                $badgeClass = 'badge-success';
                break;
            case 'RECHAZADO':
                $label = 'Rechazado';
                $badgeClass = 'badge-danger';
                break;
            case 'CANCELADO':
                $label = 'Cancelado';
                $badgeClass = 'badge-dark';
                break;
            case 'PENDIENTE':
                $label = 'Pendiente';
                $badgeClass = 'badge-danger';
                break;
        }

        return [
            'normalizado' => $normalizado,
            'label' => $label,
            'badge_class' => $badgeClass,
            'html' => construirBadgeEstadoSeguimientoListado($label, $badgeClass)
        ];
    }
}

if (!function_exists('esEstadoPrevisitaAdministrativaSeguimientoListado')) {
    function esEstadoPrevisitaAdministrativaSeguimientoListado(?string $estadoNormalizado): bool
    {
        return in_array(
            strtoupper(trim((string)$estadoNormalizado)),
            ['PROGRAMADA', 'REPROGRAMADA', 'VENCIDA'],
            true
        );
    }
}

if (!function_exists('normalizarEstadoFiltroRapidoSeguimientoListado')) {
    function normalizarEstadoFiltroRapidoSeguimientoListado(?string $estado): string
    {
        $normalizado = strtoupper(trim((string)$estado));
        if ($normalizado === 'IMPRESO') {
            return 'EMITIDO';
        }

        return $normalizado;
    }
}

if (!function_exists('esUtf8ValidoSeguimientoListado')) {
    function esUtf8ValidoSeguimientoListado(?string $texto): bool
    {
        $texto = (string)($texto ?? '');
        return $texto === '' || preg_match('//u', $texto) === 1;
    }
}

if (!function_exists('convertirEncodingTextoSeguimientoListado')) {
    function convertirEncodingTextoSeguimientoListado(string $texto, string $origen): string
    {
        if ($texto === '') {
            return '';
        }

        if (function_exists('iconv')) {
            $convertido = @iconv($origen, 'UTF-8//IGNORE', $texto);
            if (is_string($convertido) && $convertido !== '') {
                return $convertido;
            }
        }

        if (function_exists('mb_convert_encoding')) {
            $convertido = @mb_convert_encoding($texto, 'UTF-8', $origen);
            if (is_string($convertido) && $convertido !== '') {
                return $convertido;
            }
        }

        return $texto;
    }
}

if (!function_exists('reinterpretarUtf8ComoSingleByteSeguimientoListado')) {
    function reinterpretarUtf8ComoSingleByteSeguimientoListado(string $texto, string $destino): string
    {
        if ($texto === '' || !esUtf8ValidoSeguimientoListado($texto)) {
            return $texto;
        }

        if (function_exists('iconv')) {
            $convertido = @iconv('UTF-8', $destino . '//IGNORE', $texto);
            if (is_string($convertido) && $convertido !== '' && esUtf8ValidoSeguimientoListado($convertido)) {
                return $convertido;
            }
        }

        return $texto;
    }
}

if (!function_exists('scoreMojibakeSeguimientoListado')) {
    function scoreMojibakeSeguimientoListado(string $texto): int
    {
        $marcas = ['Ã', 'Â', 'â', 'ð', 'ï¿½', '�'];
        $score = 0;
        foreach ($marcas as $marca) {
            $score += substr_count($texto, $marca);
        }

        return $score;
    }
}

if (!function_exists('repararTextoDescripcionSeguimientoListado')) {
    function repararTextoDescripcionSeguimientoListado(?string $texto): string
    {
        $texto = trim((string)($texto ?? ''));
        if ($texto === '') {
            return '';
        }

        if (!esUtf8ValidoSeguimientoListado($texto)) {
            $texto = convertirEncodingTextoSeguimientoListado($texto, 'Windows-1252');
        }

        $mejor = $texto;
        $scoreMejor = scoreMojibakeSeguimientoListado($mejor);

        for ($paso = 0; $paso < 3; $paso++) {
            $huboMejora = false;
            $candidatos = [];

            if (!esUtf8ValidoSeguimientoListado($mejor)) {
                foreach (['Windows-1252', 'ISO-8859-1'] as $origen) {
                    $candidatos[] = convertirEncodingTextoSeguimientoListado($mejor, $origen);
                }
            } else {
                foreach (['Windows-1252', 'ISO-8859-1'] as $destino) {
                    $candidatos[] = reinterpretarUtf8ComoSingleByteSeguimientoListado($mejor, $destino);
                }
            }

            foreach ($candidatos as $candidato) {
                if ($candidato === '' || !esUtf8ValidoSeguimientoListado($candidato)) {
                    continue;
                }

                $score = scoreMojibakeSeguimientoListado($candidato);
                if ($score < $scoreMejor) {
                    $mejor = $candidato;
                    $scoreMejor = $score;
                    $huboMejora = true;
                }
            }

            if (!$huboMejora) {
                break;
            }
        }

        $mejor = html_entity_decode($mejor, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $mejor = str_replace("\xc2\xa0", ' ', $mejor);

        return trim($mejor);
    }
}

if (!function_exists('formatearDescripcionSentenceCaseSeguimientoListado')) {
    function formatearDescripcionSentenceCaseSeguimientoListado(?string $texto): string
    {
        $texto = trim((string)($texto ?? ''));
        if ($texto === '') {
            return '';
        }

        if (
            esUtf8ValidoSeguimientoListado($texto)
            && function_exists('mb_strtolower')
            && function_exists('mb_substr')
            && function_exists('mb_strtoupper')
        ) {
            $texto = mb_strtolower($texto, 'UTF-8');
            $primeraLetra = mb_substr($texto, 0, 1, 'UTF-8');
            $resto = mb_substr($texto, 1, null, 'UTF-8');

            return mb_strtoupper($primeraLetra, 'UTF-8') . $resto;
        }

        $texto = strtolower($texto);
        return strtoupper(substr($texto, 0, 1)) . substr($texto, 1);
    }
}

if (!function_exists('resolverDescripcionSeguimientoListado')) {
    function resolverDescripcionSeguimientoListado(?string $texto): array
    {
        $textoNormalizado = repararTextoDescripcionSeguimientoListado($texto);

        $textoPlano = function_exists('textoPlanoDetalleTareaPresupuesto')
            ? textoPlanoDetalleTareaPresupuesto($textoNormalizado)
            : trim((string)$textoNormalizado);

        $textoPlano = repararTextoDescripcionSeguimientoListado($textoPlano);
        $textoPlano = preg_replace('/\s+/u', ' ', (string)$textoPlano);
        $textoPlano = trim((string)$textoPlano);

        $resumen = $textoPlano;
        if ($textoPlano !== '' && function_exists('resumirTextoSegunReglaPresupuesto')) {
            $resumen = resumirTextoSegunReglaPresupuesto($textoPlano);
        }

        $textoPlano = formatearDescripcionSentenceCaseSeguimientoListado($textoPlano);
        $resumen = formatearDescripcionSentenceCaseSeguimientoListado($resumen);

        return [
            'texto_completo' => $textoPlano,
            'resumen' => $resumen,
        ];
    }
}

function poblarDatableAll($tds, $via, $filtro, $perfil, $deleteIcon, $rangoTiempo = '30_dias', $busqueda = '', $estadoVisitaFiltro = '', $estadoPresupuestoFiltro = '', $estadoOrdenCompraFiltro = '', $soloAutorizacionesPendientes = false){

   $esBandejaOrdenCompraAdministrativa = perfilPuedeAccederSoloOrdenCompra($perfil);
   $estadoOrdenCompraFiltroNormalizado = normalizarFiltroEstadoOrdenCompraSeguimiento($estadoOrdenCompraFiltro);
   if ($esBandejaOrdenCompraAdministrativa) {
      $estadoVisitaFiltro = '';
      $estadoPresupuestoFiltro = '';
      $estadoOrdenCompraFiltroNormalizado = normalizarFiltroEstadoOrdenCompraAdministrativo($estadoOrdenCompraFiltro);
   }

   $origenFechaRango = $esBandejaOrdenCompraAdministrativa ? 'previsita_oc' : 'previsita';
   $all_registros = modGetAllRegistros($filtro, $rangoTiempo, $busqueda, $origenFechaRango);
   // Indicador de obra: una lectura agrupada para el listado.
   $indicadoresObra = perfilPuedeAdministrarAgentesSeguimiento($perfil) ? seguimientoObraIndicadores() : [];
   // v2.0: modo de cada Seguimiento (manual = al menos una asignacion de agente vigente), en una sola lectura.
   $indicadoresAgentes = perfilPuedeAdministrarAgentesSeguimiento($perfil) ? seguimientoAgentesIndicadores() : ['disponible' => false, 'manuales' => []];

   // Filtro "Aut. pend.": seguimientos con autorizacion de Pedido de materiales pendiente.
   // Solo lo aplican los perfiles que ven la alerta en el panel (consulta; no otorga permiso de autorizar).
   // El filtro unicamente restringe el conjunto ya visible: no amplia el alcance del perfil.
   $idsPrevisitaAutorizacionPendiente = null;
   if ($soloAutorizacionesPendientes && !$esBandejaOrdenCompraAdministrativa && puedeVerAutorizacionesPendientesPedidoMateriales($perfil)) {
      $idsPrevisitaAutorizacionPendiente = array_flip(obtenerIdsPrevisitaConAutorizacionPedidoMaterialesPendiente());
   }
   $modoCircuitoActivo = obtenerModoActivoCircuitoComercialPresupuestos();
   $estadoVisitaFiltro = normalizarEstadoFiltroRapidoSeguimientoListado($estadoVisitaFiltro);
   $estadoPresupuestoFiltro = normalizarEstadoFiltroRapidoSeguimientoListado($estadoPresupuestoFiltro);
	//var_dump($all_registros); die(); //[DEBUG PERMANENTE]

   $filas = "";
    		foreach ($all_registros as $key_all_registros => $value_all_registros) {

			if ($idsPrevisitaAutorizacionPendiente !== null
				&& !isset($idsPrevisitaAutorizacionPendiente[(int)$value_all_registros['id_previsita']])) {
				continue;
			}

			// El vencimiento automático sólo aplica a Programada/Reprogramada: para el resto
			// de los estados el resultado de comparaFechaHora() no se usa, así que se evita
			// calcularlo (y se evita depender de una fecha/hora que puede faltar o ser inválida
			// en registros que ya no están programados).
			if ($value_all_registros['estado_visita'] == 'Programada' || $value_all_registros['estado_visita'] == 'Reprogramada') {
				$stringFechaHora = $value_all_registros['fecha_visita']." ".$value_all_registros['hora_visita'];
				$resultadoFechaHora = comparaFechaHora($stringFechaHora, 'fh');

				// Una fecha/hora faltante o inválida no alcanza para determinar vencimiento:
				// se conserva el estado actual en lugar de forzar una transición automática.
				if (isset($resultadoFechaHora['statusFechaHora']) && $resultadoFechaHora['statusFechaHora'] == 'anterior') {
					$tabla = 'previsitas';
					$arraySet = ['estado_visita' => 'Vencida'];
					$arrayWhere = [
						['columna' => 'id_previsita', 'condicion' => '=', 'valorCompara' => $value_all_registros['id_previsita']]
					];
					$callType = false;
					$valueStatus = false;
					$resultadoUpdate = simpleUpdateInDB($tabla, $arraySet, $arrayWhere, $callType, $valueStatus);
					if($resultadoUpdate == true){$value_all_registros['estado_visita'] = 'Vencida';}
				}
			}

		  $estadoVisitaVisual = resolverBadgeEstadoVisitaSeguimientoListado($value_all_registros['estado_visita'] ?? '');
          $esPrevisitaAdministrativa = esEstadoPrevisitaAdministrativaSeguimientoListado($estadoVisitaVisual['normalizado'] ?? '');

		  $presupuestoHtml = '';
		  $estadoVisiblePresupuestoNormalizado = '';
		  $estadoOrdenCompraCalculado = resolverEstadoOrdenCompraCalculado(null);
		  $ordenCompraHtml = construirBadgeOrdenCompraSeguimientoListado(
              $estadoOrdenCompraCalculado,
              $perfil
          );
		  $mostrarIconoDocumentosEmitidos = false;
		  $mostrarIconoHistorialPresupuesto = false;
		  $editarBloqueadoComercial = false;
		  $editarBloqueadoVisita = false;
		  $editarBloqueadoEstado = '';
		  $editarBloqueadoTooltip = 'Editar';

		  if ($estadoVisitaVisual['normalizado'] === 'CANCELADA') {
		  	$editarBloqueadoVisita = true;
		  	$editarBloqueadoTooltip = 'La edicion no esta disponible para pre-visitas canceladas.';
		  }

		  if ($estadoVisitaVisual['normalizado'] === 'EJECUTADA') {
            $estadoPresupuesto = isset($value_all_registros['estado_presupuesto']) ? $value_all_registros['estado_presupuesto'] : null;
            $estadoComercialSimulacion = isset($value_all_registros['estado_comercial_simulacion']) ? $value_all_registros['estado_comercial_simulacion'] : '';
            $estadoComercialSmtp = isset($value_all_registros['estado_comercial_smtp']) ? $value_all_registros['estado_comercial_smtp'] : '';
            $totalDocumentosEmitidos = (int)($value_all_registros['total_documentos_emitidos'] ?? 0);
            $totalHistorialComercialActivo = $modoCircuitoActivo === 'smtp'
                ? (int)($value_all_registros['total_historial_comercial_smtp'] ?? 0)
                : (int)($value_all_registros['total_historial_comercial_simulacion'] ?? 0);
            $ordenCompraActiva = !empty($value_all_registros['oc_id_orden_compra'])
                ? [
                    'id_orden_compra' => (int)$value_all_registros['oc_id_orden_compra'],
                    'numero_oc' => (string)($value_all_registros['oc_numero_oc'] ?? ''),
                    'estado' => (string)($value_all_registros['oc_estado'] ?? 'cargada'),
                ]
                : null;

            $presupuestoActual = [
                'estado' => $estadoPresupuesto,
                'estado_comercial_simulacion' => $estadoComercialSimulacion,
                'estado_comercial_smtp' => $estadoComercialSmtp,
            ];

            $estadoVisiblePresupuesto = resolverEstadoVisiblePresupuestoDesdePresupuesto(
                $presupuestoActual,
                $modoCircuitoActivo
            );
            $estadoComercialActivo = obtenerEstadoComercialActivoDesdePresupuesto(
                $presupuestoActual,
                $modoCircuitoActivo
            );
            $estadoOrdenCompraCalculado = resolverEstadoOrdenCompraCalculado($estadoComercialActivo, $ordenCompraActiva);
            $ordenCompraHtml = construirBadgeOrdenCompraSeguimientoListado($estadoOrdenCompraCalculado, $perfil);

            if ($estadoPresupuesto === null || $estadoPresupuesto === '') {
                $presupuestoVisual = resolverBadgeEstadoPresupuestoSeguimientoListado('PENDIENTE');
            } else {
                $presupuestoVisual = resolverBadgeEstadoPresupuestoSeguimientoListado($estadoVisiblePresupuesto);
                $mostrarIconoDocumentosEmitidos = $totalDocumentosEmitidos > 0;
                $mostrarIconoHistorialPresupuesto = $estadoComercialActivo !== '' || $totalHistorialComercialActivo > 0;

                    $editarBloqueadoEstado = $estadoComercialActivo !== ''
                        ? $estadoComercialActivo
                        : $presupuestoVisual['normalizado'];
                    $editarBloqueadoComercial = estadoBloqueaEdicionComercialPresupuesto($editarBloqueadoEstado);
                    if ($editarBloqueadoComercial) {
                        $editarBloqueadoTooltip = mensajeBloqueoEdicionComercialPresupuesto($editarBloqueadoEstado);
                    }
            }

            $presupuestoHtml = $presupuestoVisual['html'];
            $estadoVisiblePresupuestoNormalizado = $presupuestoVisual['normalizado'];
		  }

          if ($esBandejaOrdenCompraAdministrativa) {
            $esOrdenCompraGestionable = !empty($estadoOrdenCompraCalculado['habilitada']);
            $esOrdenCompraPendiente = $esOrdenCompraGestionable
                && estadoOrdenCompraCoincideConFiltroAdministrativo($estadoOrdenCompraCalculado, 'pendientes');

            if ($estadoOrdenCompraFiltroNormalizado === 'previsita') {
                if (!$esPrevisitaAdministrativa) {
                    continue;
                }
            } elseif ($estadoOrdenCompraFiltroNormalizado === 'pendientes_previsita') {
                if (!$esOrdenCompraPendiente && !$esPrevisitaAdministrativa) {
                    continue;
                }
            } else {
                if (!$esOrdenCompraGestionable) {
                    continue;
                }

                if (!estadoOrdenCompraCoincideConFiltroAdministrativo($estadoOrdenCompraCalculado, $estadoOrdenCompraFiltroNormalizado)) {
                    continue;
                }
            }
          } elseif ($estadoOrdenCompraFiltroNormalizado !== '') {
            if (!estadoOrdenCompraCoincideConFiltroSeguimiento($estadoOrdenCompraCalculado, $estadoOrdenCompraFiltroNormalizado)) {
                continue;
            }
          }

          if ($esBandejaOrdenCompraAdministrativa && $esPrevisitaAdministrativa && empty($estadoOrdenCompraCalculado['habilitada'])) {
            $ordenCompraHtml = construirBadgeEstadoSeguimientoListado('Previsita', 'badge-info');
          }

          if ($estadoVisitaFiltro !== '' && $estadoVisitaVisual['normalizado'] !== $estadoVisitaFiltro) {
            continue;
          }

          if ($estadoPresupuestoFiltro !== '' && $estadoVisiblePresupuestoNormalizado !== $estadoPresupuestoFiltro) {
            continue;
          }

          $filas .= '<tr data-id="'.$value_all_registros['id_previsita'].'" data-estado-visita="'.escapeHtmlSeguimientoListado($estadoVisitaVisual['normalizado']).'" data-estado-presupuesto="'.escapeHtmlSeguimientoListado($estadoVisiblePresupuestoNormalizado).'">';

			  $clases = '';
			  foreach ($tds as $key_tds => $value_tds) {   		  	
	   		  switch ($value_tds) {
		   		  	case 'log_alta':
		   		  		$filas .= '<td>'.date('d-m-Y', strtotime($value_all_registros[$value_tds])).'</td>';
		   		  	break;
		   		  
		   		   case 'estado_visita':
                    $clases = $estadoVisitaVisual['text_class'];
                    $filas .= '<td class="text-center align-middle">'.$estadoVisitaVisual['html'].'</td>';
		   		   break;

		   		  case 'fecha_visita':
		   		  		$filas .= '<td class="'.$clases.'"><strong>'.date('d-m-Y', strtotime($value_all_registros[$value_tds])).'</strong></td>';
		   		  break;	

		   		  case 'hora_visita':
		   		  		$filas .= '<td class="'.$clases.'"><strong>'.$value_all_registros[$value_tds].'</strong></td>';
		   		  break;	

		   		  case 'razon_social':
		   		  		$filas .= '<td class="seguimiento-col-razon-social"><strong>'.escapeHtmlSeguimientoListado($value_all_registros[$value_tds]).'</strong></td>';
		   		  break;

		   		  case 'requerimiento_tecnico':
                        $descripcionSeguimiento = resolverDescripcionSeguimientoListado($value_all_registros[$value_tds] ?? '');
                        $descripcionCompleta = $descripcionSeguimiento['texto_completo'];
                        $descripcionResumen = $descripcionSeguimiento['resumen'];
                        $descripcionHtml = $descripcionResumen !== ''
                            ? '<span class="seguimiento-descripcion-corta" title="'.escapeHtmlSeguimientoListado($descripcionCompleta).'">'.escapeHtmlSeguimientoListado($descripcionResumen).'</span>'
                            : '<span class="text-muted">-</span>';
		   		  		$filas .= '<td class="align-middle seguimiento-col-descripcion" data-search="'.escapeHtmlSeguimientoListado($descripcionCompleta).'">'.$descripcionHtml.'</td>';
		   		  break;

		   		  default:
		   		  		$filas .= '<td>'.$value_all_registros[$value_tds].'</td>';
		   		  break;
		   		  }

	   		  }

		  // Columna Presupuesto (solo si la visita está Ejecutada)
		  $presupuestoHtml = $presupuestoHtml; // legado: el estado ya fue calculado arriba
		  $mostrarIconoDocumentosEmitidos = $mostrarIconoDocumentosEmitidos;
		  $mostrarIconoHistorialPresupuesto = $mostrarIconoHistorialPresupuesto;
		  $editarBloqueadoComercial = $editarBloqueadoComercial;
		  $editarBloqueadoEstado = $editarBloqueadoEstado;
		  $editarBloqueadoTooltip = $editarBloqueadoTooltip;

		  if (false && isset($value_all_registros['estado_visita']) && $value_all_registros['estado_visita'] === 'Ejecutada') { // legado

		  	$estadoPresupuesto = isset($value_all_registros['estado_presupuesto']) ? $value_all_registros['estado_presupuesto'] : null;
		  	$estadoComercialSimulacion = isset($value_all_registros['estado_comercial_simulacion']) ? $value_all_registros['estado_comercial_simulacion'] : '';
		  	$estadoComercialSmtp = isset($value_all_registros['estado_comercial_smtp']) ? $value_all_registros['estado_comercial_smtp'] : '';
		  	$totalDocumentosEmitidos = (int)($value_all_registros['total_documentos_emitidos'] ?? 0);
		  	$totalHistorialComercialActivo = $modoCircuitoActivo === 'smtp'
		  		? (int)($value_all_registros['total_historial_comercial_smtp'] ?? 0)
		  		: (int)($value_all_registros['total_historial_comercial_simulacion'] ?? 0);

		  	$presupuestoActual = [
		  		'estado' => $estadoPresupuesto,
		  		'estado_comercial_simulacion' => $estadoComercialSimulacion,
		  		'estado_comercial_smtp' => $estadoComercialSmtp,
		  	];

		  	$estadoVisiblePresupuesto = resolverEstadoVisiblePresupuestoDesdePresupuesto(
		  		$presupuestoActual,
		  		$modoCircuitoActivo
		  	);
		  	$estadoComercialActivo = obtenerEstadoComercialActivoDesdePresupuesto(
		  		$presupuestoActual,
		  		$modoCircuitoActivo
		  	);

		  	// Si no existe presupuesto asociado, la leyenda es Pendiente (en rojo)
		  	if ($estadoPresupuesto === null || $estadoPresupuesto === '') {
		  		$presupuestoHtml = '<span class="text-danger"><strong>Pendiente</strong></span>';
		  	} else {

		  		// Mapeo de colores por estado
		  		$claseEstado = 'text-secondary'; // default conservador

		  		$estadoPresupuestoKey = strtoupper(trim((string)$estadoVisiblePresupuesto));
		  		$estadoPresupuestoLabel = trim((string)$estadoVisiblePresupuesto);
		  		$mostrarIconoDocumentosEmitidos = $totalDocumentosEmitidos > 0;
		  		$mostrarIconoHistorialPresupuesto = $estadoComercialActivo !== '' || $totalHistorialComercialActivo > 0;

		  		switch ($estadoPresupuestoKey) {
		  			case 'BORRADOR':
		  				$claseEstado = 'text-secondary';
		  				$estadoPresupuestoLabel = 'Borrador';
		  				break;
		  			case 'IMPRESO':
		  			case 'EMITIDO':
		  				$claseEstado = 'text-info';
		  				$estadoPresupuestoLabel = 'Emitido';
		  				break;
		  			case 'ENVIADO':
		  				$claseEstado = 'text-primary';
		  				$estadoPresupuestoLabel = 'Enviado';
		  				break;
		  			case 'RECIBIDO':
		  				$claseEstado = 'text-success';
		  				$estadoPresupuestoLabel = 'Recibido';
		  				break;
		  			case 'RESOLICITADO':
		  				$claseEstado = 'text-warning';
		  				$estadoPresupuestoLabel = 'Resolicitado';
		  				break;
		  			case 'APROBADO':
		  				$claseEstado = 'text-success';
		  				$estadoPresupuestoLabel = 'Aprobado';
		  				break;
		  			case 'RECHAZADO':
		  				$claseEstado = 'text-danger';
		  				$estadoPresupuestoLabel = 'Rechazado';
		  				break;
		  			case 'CANCELADO':
		  				$claseEstado = 'text-dark';
		  				$estadoPresupuestoLabel = 'Cancelado';
		  				break;
		  			case 'PENDIENTE':
		  				// Si el registro existe pero está en Pendiente, lo mantenemos en rojo también
		  				$claseEstado = 'text-danger';
		  				$estadoPresupuestoLabel = 'Pendiente';
		  				break;
		  		}

                    $editarBloqueadoEstado = $estadoComercialActivo !== ''
                        ? $estadoComercialActivo
                        : $estadoPresupuestoKey;
                    $editarBloqueadoComercial = estadoBloqueaEdicionComercialPresupuesto($editarBloqueadoEstado);
                    if ($editarBloqueadoComercial) {
                        $editarBloqueadoTooltip = mensajeBloqueoEdicionComercialPresupuesto($editarBloqueadoEstado);
                    }

		  		$presupuestoHtml = '<span class="'.$claseEstado.'"><strong>'.$estadoPresupuestoLabel.'</strong></span>';
		  	}
		  }

		  // Presupuesto + Orden de compra
          $ordenCompraOrdenListado = 9;
          if (($estadoOrdenCompraCalculado['estado'] ?? '') === 'pendiente') {
            $ordenCompraOrdenListado = 1;
          } elseif ($esPrevisitaAdministrativa) {
            $ordenCompraOrdenListado = 2;
          } elseif (!empty($estadoOrdenCompraCalculado['habilitada'])) {
            $ordenCompraOrdenListado = 0;
          }

          $filas .= '<td class="text-center align-middle">'.$presupuestoHtml.'</td><td class="text-center align-middle" data-order="'.$ordenCompraOrdenListado.'">'.$ordenCompraHtml.'</td>';

			// acciones				
			$filas .= '<td class="text-left pl-3" style="white-space: nowrap;">';

			if (perfilPuedeAccederSoloOrdenCompra($perfil)) {
				$filas .= '<i class="v-icon-accion p-1 fas fa-solid fa-eye"
							data-accion="visual"
							data-bloqueo-comercial="'.($editarBloqueadoComercial ? '1' : '0').'"
							data-estado-bloqueo="'.htmlspecialchars(etiquetaEstadoComercialPresupuestoLock($editarBloqueadoEstado), ENT_QUOTES, 'UTF-8').'"
							data-toggle="tooltip"
							title="'.htmlspecialchars($editarBloqueadoComercial ? $editarBloqueadoTooltip : 'Visualizar', ENT_QUOTES, 'UTF-8').'"></i>';

				$filas .= '<i class="v-icon-accion p-1 fas fa-edit"
							data-accion="editar"
							data-bloqueo-comercial="0"
							data-estado-bloqueo=""
							data-toggle="tooltip"
							title="Editar"></i>';

				if (perfilPuedeAccederSeguimientoOrdenCompra($perfil, $estadoOrdenCompraCalculado)) {
					$filas .= '<i class="v-icon-accion p-1 fas fa-file-invoice-dollar"
								data-accion="orden_compra_seguimiento"
								data-toggle="tooltip"
								title="Gestionar orden de compra"></i>';
				}

				if (perfilPuedeVerPanelAnaliticaSeguimiento($perfil)) {
					$filas .= '<i class="v-icon-accion p-1 fas fa-chart-line"
								data-accion="dashboard_seguimiento"
								data-id="'.$value_all_registros['id_previsita'].'"
								data-toggle="tooltip"
								title="Dashboard de seguimiento"></i>';
				}
				$filas .= '</td>';
				$filas .='</tr>';
				continue;
			}

			$filas .= '<i class="v-icon-accion p-1 fas fa-solid fa-eye"
						data-accion="visual"
						data-bloqueo-comercial="'.($editarBloqueadoComercial ? '1' : '0').'"
						data-estado-bloqueo="'.htmlspecialchars(etiquetaEstadoComercialPresupuestoLock($editarBloqueadoEstado), ENT_QUOTES, 'UTF-8').'"
						data-toggle="tooltip"
						title="'.htmlspecialchars($editarBloqueadoComercial ? $editarBloqueadoTooltip : 'Visualizar', ENT_QUOTES, 'UTF-8').'"></i>';

			if (!$editarBloqueadoComercial && !$editarBloqueadoVisita && perfilPuedeVerSeguimientoCompletoOrdenCompra($perfil)) {
				$filas .= '<i class="v-icon-accion p-1 fas fa-edit"
							data-accion="editar"
							data-bloqueo-comercial="0"
							data-estado-bloqueo=""
							data-toggle="tooltip"
							title="Editar"></i>';
			}

			if (
				in_array(normalizarPerfilOrdenCompraSeguimiento($perfil), ['Super Administrador', 'Administrador'], true)
				&& !empty($estadoOrdenCompraCalculado['habilitada'])
			) {
				$filas .= '<i class="v-icon-accion p-1 fas fa-file-invoice"
							data-accion="orden_compra_seguimiento"
							data-toggle="tooltip"
							title="Ver / gestionar Orden de compra"></i>';
			}

			$filas .= '<i class="v-icon-accion p-1 fas fa-paperclip" 
						style="pointer-events:none;opacity:.4;" 
						data-accion="adjunto" 
						data-toggle="tooltip" 
						title="Ver adjuntos"></i>';

			if ($mostrarIconoDocumentosEmitidos) {
				$filas .= '<i class="v-icon-accion p-1 fas fa-file-pdf" 
							data-accion="documentos_emitidos" 
							data-toggle="tooltip" 
							title="Documentos emitidos"></i>';
			}

			if ($mostrarIconoHistorialPresupuesto) {
				$filas .= '<i class="v-icon-accion p-1 fas fa-history" 
							data-accion="historial" 
							data-toggle="tooltip" 
							title="Historial de presupuesto"></i>';
			}

			if (perfilPuedeVerPanelAnaliticaSeguimiento($perfil)) {
				$filas .= '<i class="v-icon-accion p-1 fas fa-chart-line"
							data-accion="dashboard_seguimiento"
							data-id="'.$value_all_registros['id_previsita'].'"
							data-toggle="tooltip"
							title="Dashboard de seguimiento"></i>';
			}

			// Con OC cargada se puede asignar. Sin ella, solo se muestra la vinculacion existente.
			if (perfilPuedeAdministrarAgentesSeguimiento($perfil)) {
				$ocCargadaFila = ($estadoOrdenCompraCalculado['estado'] ?? '') === 'cargada';
				$tieneObra = isset($indicadoresObra[(int)$value_all_registros['id_previsita']]);
				$modoManual = isset($indicadoresAgentes['manuales'][(int)$value_all_registros['id_previsita']]);

				// v2.0: gris = modo automatico, verde = modo manual (el color no es el unico indicador: tooltip y modal lo dicen).
				// Con OC cargada se puede abrir para asignar; sin ella, solo si ya hay asignaciones vigentes (consultar y quitar).
				if ($ocCargadaFila || $modoManual) {
					$filas .= '<i class="v-icon-accion p-1 fa-solid fa-people-roof"
								style="color:'.($modoManual ? '#288329' : '#6C757D').';"
								data-accion="asignar_agentes"
								data-modo="'.($modoManual ? 'manual' : 'automatico').'"
								data-id="'.$value_all_registros['id_previsita'].'"
								data-toggle="tooltip"
								title="'.($modoManual ? 'Asignaci&oacute;n de agentes: modo manual' : 'Asignaci&oacute;n de agentes: modo autom&aacute;tico').'"></i>';
				}


				if ($ocCargadaFila || $tieneObra) {
					$filas .= '<i class="v-icon-accion '.($tieneObra ? 'text-success' : 'text-warning').' p-1 fa-solid fa-location-dot"
								data-accion="asignar_obra"
								data-id="'.$value_all_registros['id_previsita'].'"
								data-toggle="tooltip"
								title="Asignaci&oacute;n de obra"></i>';
				}
			}

			if (in_array($perfil, $deleteIcon)){ 				
				$filas .= '<i class="v-icon-accion text-danger p-1 fas fa-trash-alt" 
							data-accion="delete" 
							data-id="'.$value_all_registros['id_previsita'].'" 
							data-toggle="tooltip" 
							title="Eliminar"></i>';
			}				

			$filas .= '</td>';
			$filas .='</tr>';
   		}	

	//var_dump($filas); die();
	if($via != 'ajax'){
		return $filas;
	}else{
		echo json_encode($filas);
	}

}

if (isset($_POST['ajax']) && $_POST['ajax'] == 'on') {
    header('Content-Type: application/json; charset=utf-8');

    // Control de acceso previo a cualquier consulta: sesion activa y perfil con acceso al listado.
    // Misma convencion de respuesta que pedidoMaterialesController (401 sin sesion / 403 sin permiso).
    if (empty($_SESSION['usuario']['id_usuario']) && function_exists('restaurarSesionDesdeRecordarmeLogin')) {
        restaurarSesionDesdeRecordarmeLogin();
    }
    if (empty($_SESSION['usuario']['id_usuario'])) {
        http_response_code(401);
        echo json_encode(array('success' => false, 'message' => 'No hay sesion de usuario activa.', 'data' => array(), 'errors' => array()));
        exit;
    }
    if (!perfilPuedeConsultarListadoSeguimiento($_SESSION['usuario']['perfil'] ?? null)) {
        http_response_code(403);
        echo json_encode(array('success' => false, 'message' => 'El perfil no tiene permiso para consultar el listado de Seguimiento.', 'data' => array(), 'errors' => array()));
        exit;
    }

    $perfil = $_SESSION['usuario']['perfil'] ?? null;
    $deleteIcon = array('Super Administrador', 'Administrador');

    poblarDatableAll(
        $_POST['tds'],
        'ajax',
        $_POST['filtro'],
        $perfil,
        $deleteIcon,
        $_POST['tiempo'] ?? '30_dias',
        $_POST['busqueda'] ?? '',
        $_POST['estado_visita'] ?? '',
        $_POST['estado_presupuesto'] ?? '',
        $_POST['estado_oc'] ?? '',
        ($_POST['aut_pend'] ?? '') === '1'
    );
}

?>
