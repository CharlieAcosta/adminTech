<?php
// Evita rutas relativas fr�giles tipo "03-controller../..."
$BASE = __DIR__;

// ../03-controller/presupuestos_guardar.php
header('Content-Type: application/json; charset=utf-8');

require_once $BASE . '/../04-modelo/presupuestoGeneradoModel.php';
require_once $BASE . '/../04-modelo/presupuestoDocumentosEmitidosModel.php';
require_once $BASE . '/../04-modelo/presupuestoDocumentosEmitidosEnviosModel.php';
require_once $BASE . '/../04-modelo/presupuestoIntervencionesModel.php';
require_once $BASE . '/../04-modelo/presupuestoComercialLockModel.php';
require_once $BASE . '/../04-modelo/previsitaWorkflowModel.php';
require_once $BASE . '/../04-modelo/ordenCompraWorkflowModel.php';
require_once $BASE . '/../04-modelo/seguimientoDashboardModel.php';
require_once $BASE . '/../04-modelo/seguimientoAgentesModel.php';
require_once $BASE . '/../04-modelo/seguimientoObraModel.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!function_exists('obtenerIdUsuarioSolicitudPresupuesto')) {
    function obtenerIdUsuarioSolicitudPresupuesto(): int
    {
        $idSesion = isset($_SESSION['usuario']['id_usuario']) ? (int)$_SESSION['usuario']['id_usuario'] : 0;
        if ($idSesion > 0) {
            return $idSesion;
        }

        $idPost = isset($_POST['id_usuario']) ? (int)$_POST['id_usuario'] : 0;
        if ($idPost > 0) {
            return $idPost;
        }

        return 0;
    }
}

if (!function_exists('obtenerPerfilUsuarioSolicitudPresupuesto')) {
    function obtenerPerfilUsuarioSolicitudPresupuesto(): string
    {
        return trim((string)($_SESSION['usuario']['perfil'] ?? ''));
    }
}

if (!function_exists('perfilPuedeConsultarDocumentoAprobadoPresupuesto')) {
    function perfilPuedeConsultarDocumentoAprobadoPresupuesto(?string $perfil): bool
    {
        return perfilPuedeEditarOrdenCompra($perfil)
            || perfilSoloPuedeVerOrdenCompra($perfil)
            || perfilPuedeVerSeguimientoCompletoOrdenCompra($perfil)
            || perfilPuedeAccederSoloOrdenCompra($perfil);
    }
}

if (!function_exists('validarAccesoDocumentoAprobadoPresupuesto')) {
    function validarAccesoDocumentoAprobadoPresupuesto(): array
    {
        $idUsuario = (int)($_SESSION['usuario']['id_usuario'] ?? 0);
        $perfil = obtenerPerfilUsuarioSolicitudPresupuesto();

        if ($idUsuario <= 0 || $perfil === '') {
            return ['ok' => false, 'status' => 401, 'msg' => 'No hay sesion de usuario activa.'];
        }

        if (!perfilPuedeConsultarDocumentoAprobadoPresupuesto($perfil)) {
            return ['ok' => false, 'status' => 403, 'msg' => 'El perfil no tiene permiso para consultar el presupuesto aprobado.'];
        }

        return ['ok' => true, 'status' => 200, 'id_usuario' => $idUsuario, 'perfil' => $perfil];
    }
}

if (!function_exists('leerEnteroPositivoSolicitudPresupuesto')) {
    function leerEnteroPositivoSolicitudPresupuesto(string $campo): ?int
    {
        $valor = $_POST[$campo] ?? null;
        if (!is_string($valor) && !is_int($valor)) {
            return null;
        }

        $valor = trim((string)$valor);
        if (!preg_match('/^[1-9]\d*$/D', $valor)) {
            return null;
        }

        $entero = filter_var($valor, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return $entero === false ? null : (int)$entero;
    }
}

if (!function_exists('validarAccesoGenerarPresupuestoDesdeVisita')) {
    function validarAccesoGenerarPresupuestoDesdeVisita(): array
    {
        $idUsuario = (int)($_SESSION['usuario']['id_usuario'] ?? 0);
        $perfil = obtenerPerfilUsuarioSolicitudPresupuesto();

        if ($idUsuario <= 0 || $perfil === '') {
            return ['ok' => false, 'status' => 401, 'msg' => 'No hay sesion de usuario activa.'];
        }

        if (!perfilPuedeVerSeguimientoCompletoOrdenCompra($perfil)) {
            return ['ok' => false, 'status' => 403, 'msg' => 'El perfil no tiene permiso para generar Presupuesto desde Visita.'];
        }

        return ['ok' => true, 'status' => 200, 'id_usuario' => $idUsuario, 'perfil' => $perfil];
    }
}

if (!function_exists('responderJsonPresupuesto')) {
    function responderJsonPresupuesto(array $payload, int $status = 200): void
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
if (!function_exists('validarSolicitudAgentesSeguimiento')) {
    // Validador compartido conservado para administrar la obra del Seguimiento. Responde y corta si algo falla;
    // devuelve [id_previsita, actor] (los permisos nunca se toman de lo enviado por JavaScript).
    function validarSolicitudAgentesSeguimiento(): array
    {
        $idUsuario = (int)($_SESSION['usuario']['id_usuario'] ?? 0);
        $perfil = obtenerPerfilUsuarioSolicitudPresupuesto();
        if ($idUsuario <= 0 || $perfil === '') {
            responderJsonPresupuesto(['ok' => false, 'msg' => 'No hay sesion de usuario activa.'], 401);
        }
        if (!perfilPuedeAdministrarAgentesSeguimiento($perfil)) {
            responderJsonPresupuesto(['ok' => false, 'msg' => 'El perfil no tiene permiso para administrar agentes del seguimiento.'], 403);
        }

        $idPrevisita = leerEnteroPositivoSolicitudPresupuesto('id_previsita');
        if ($idPrevisita === null) {
            responderJsonPresupuesto(['ok' => false, 'msg' => 'Seguimiento invalido.'], 422);
        }

        return [
            $idPrevisita,
            [
                'id_usuario' => $idUsuario,
                'email' => (string)($_SESSION['usuario']['email'] ?? ''),
                'perfil' => $perfil,
            ],
        ];
    }
}

if (!function_exists('obtenerPerfilEfectivoVerificadoSolicitudPresupuesto')) {
    /**
     * v2.1: perfil EFECTIVO del usuario de la sesion, verificado contra la base en CADA consulta (la sesion solo se
     * refresca al cargar paginas). Nunca se toma un perfil enviado por el navegador. Usuario inexistente, no Activo o
     * eliminado => null. Respeta el simulador de acceso (disfrazController): el perfil simulado solo rige si el perfil REAL
     * en la base es Super Administrador y el simulado es uno de los perfiles simulables; en cualquier otro caso se usa el
     * perfil real. No modifica la sesion.
     */
    function obtenerPerfilEfectivoVerificadoSolicitudPresupuesto(mysqli $db, int $idUsuario): ?string
    {
        if ($idUsuario <= 0) {
            return null;
        }

        $stmt = mysqli_prepare($db, 'SELECT perfil, estado, log_accion FROM usuarios WHERE id_usuario = ? LIMIT 1');
        if (!$stmt) {
            throw new RuntimeException('No se pudo verificar el usuario.');
        }
        mysqli_stmt_bind_param($stmt, 'i', $idUsuario);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $usuario = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);

        return resolverPerfilEfectivoDesdeUsuarioYSimulacion($usuario ?: null, $_SESSION['disfraz'] ?? null);
    }
}
if (!function_exists('metadatosPublicosDocumentoAprobadoPresupuesto')) {
    function metadatosPublicosDocumentoAprobadoPresupuesto(array $documento): array
    {
        return [
            'disponible' => !empty($documento['disponible']),
            'id_documento_emitido' => isset($documento['id_documento_emitido'])
                ? (int)$documento['id_documento_emitido']
                : null,
            'nombre_archivo' => (string)($documento['nombre_archivo'] ?? ''),
            'fecha_emision' => (string)($documento['fecha_emision'] ?? ''),
            'fecha_envio' => (string)($documento['fecha_envio'] ?? ''),
            'fecha_aprobacion' => (string)($documento['fecha_aprobacion'] ?? ''),
            'modo_circuito' => (string)($documento['modo_circuito'] ?? ''),
            'mensaje' => (string)($documento['mensaje'] ?? ''),
        ];
    }
}

if (($_GET['accion'] ?? '') === 'ver_presupuesto_aprobado') {
    $accesoDocumento = validarAccesoDocumentoAprobadoPresupuesto();
    if (empty($accesoDocumento['ok'])) {
        http_response_code((int)$accesoDocumento['status']);
        echo htmlspecialchars((string)$accesoDocumento['msg'], ENT_QUOTES, 'UTF-8');
        exit;
    }

    $idPresupuesto = isset($_GET['id_presupuesto']) ? (int)$_GET['id_presupuesto'] : 0;
    $idPrevisita = isset($_GET['id_previsita']) ? (int)$_GET['id_previsita'] : 0;
    $idDocumentoSolicitado = isset($_GET['id_documento_emitido']) ? (int)$_GET['id_documento_emitido'] : 0;
    $documento = resolverDocumentoAprobadoVigentePresupuesto($idPresupuesto, $idPrevisita);

    if (
        empty($documento['disponible'])
        || $idDocumentoSolicitado <= 0
        || (int)($documento['id_documento_emitido'] ?? 0) !== $idDocumentoSolicitado
        || empty($documento['ruta_absoluta'])
    ) {
        http_response_code(404);
        echo htmlspecialchars(
            (string)($documento['mensaje'] ?? 'El presupuesto aprobado no esta disponible.'),
            ENT_QUOTES,
            'UTF-8'
        );
        exit;
    }

    $rutaAbsoluta = (string)$documento['ruta_absoluta'];
    $nombreArchivo = trim((string)($documento['nombre_archivo'] ?? 'presupuesto-aprobado.pdf'));
    if ($nombreArchivo === '') {
        $nombreArchivo = 'presupuesto-aprobado.pdf';
    }
    if (!preg_match('/\.pdf$/i', $nombreArchivo)) {
        $nombreArchivo .= '.pdf';
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n"], '', $nombreArchivo) . '"');
    header('Content-Length: ' . filesize($rutaAbsoluta));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($rutaAbsoluta);
    exit;
}

if (!function_exists('enriquecerRespuestaHistorialComercialPresupuestoParaUsuario')) {
    function enriquecerRespuestaHistorialComercialPresupuestoParaUsuario(array $respuesta, ?int $idUsuario = null, ?string $perfil = null): array
    {
        $idUsuario = $idUsuario ?? obtenerIdUsuarioSolicitudPresupuesto();
        $perfil = $perfil !== null ? $perfil : obtenerPerfilUsuarioSolicitudPresupuesto();

        return agregarAccionReaperturaDisponibleHistorialComercialPresupuesto(
            $respuesta,
            (int)$idUsuario,
            $perfil
        );
    }
}

try {
    // ---- Validaciones b�sicas
    if (($_POST['via'] ?? '') !== 'ajax') {
        throw new RuntimeException('Acceso inv�lido');
    }

    $funcion = $_POST['funcion'] ?? '';

    switch ($funcion) {
        case 'generarPresupuestoDesdeVisita':
        case 'generar_presupuesto_desde_visita':
            $accesoGeneracion = validarAccesoGenerarPresupuestoDesdeVisita();
            if (empty($accesoGeneracion['ok'])) {
                responderJsonPresupuesto([
                    'ok' => false,
                    'status' => false,
                    'msg' => (string)$accesoGeneracion['msg'],
                ], (int)$accesoGeneracion['status']);
            }

            $idPrevisita = leerEnteroPositivoSolicitudPresupuesto('id_previsita');
            if ($idPrevisita === null) {
                responderJsonPresupuesto([
                    'ok' => false,
                    'status' => false,
                    'msg' => 'La pre-visita debe ser un entero positivo.',
                ], 400);
            }

            try {
                $resultado = generarPresupuestoDesdeVisita(
                    $idPrevisita,
                    (int)$accesoGeneracion['id_usuario']
                );

                responderJsonPresupuesto($resultado, 200);
            } catch (Throwable $e) {
                $codigo = (int)$e->getCode();
                $httpStatus = in_array($codigo, [400, 401, 403, 404, 409, 422], true) ? $codigo : 500;
                if ($httpStatus === 500) {
                    error_log('generarPresupuestoDesdeVisita controller: ' . $e->getMessage());
                }

                responderJsonPresupuesto([
                    'ok' => false,
                    'status' => false,
                    'msg' => $httpStatus === 500 ? 'No se pudo generar el Presupuesto desde la Visita.' : $e->getMessage(),
                ], $httpStatus);
            }
        case 'obtenerDisponibilidadPresupuestoAprobado':
            $accesoDocumento = validarAccesoDocumentoAprobadoPresupuesto();
            if (empty($accesoDocumento['ok'])) {
                http_response_code((int)$accesoDocumento['status']);
                echo json_encode([
                    'ok' => false,
                    'msg' => (string)$accesoDocumento['msg'],
                    'documento' => null,
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $idPresupuesto = isset($_POST['id_presupuesto']) ? (int)$_POST['id_presupuesto'] : 0;
            $idPrevisita = isset($_POST['id_previsita']) ? (int)$_POST['id_previsita'] : 0;
            $documento = resolverDocumentoAprobadoVigentePresupuesto($idPresupuesto, $idPrevisita);

            echo json_encode([
                'ok' => true,
                'msg' => (string)($documento['mensaje'] ?? ''),
                'documento' => metadatosPublicosDocumentoAprobadoPresupuesto($documento),
            ], JSON_UNESCAPED_UNICODE);
            exit;

        case 'obtenerContextoPrecioPresupuesto':
        case 'obtenerContextoPrecioCatalogoPresupuestoDinamico':
            $idUsuarioSesion = isset($_SESSION['usuario']['id_usuario']) ? (int)$_SESSION['usuario']['id_usuario'] : 0;
            $perfilSesion = obtenerPerfilUsuarioSolicitudPresupuesto();
            if ($idUsuarioSesion <= 0 || $perfilSesion === '') {
                http_response_code(401);
                echo json_encode(['ok' => false, 'mensaje' => 'No hay sesion de usuario activa.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!perfilPuedeVerSeguimientoCompletoOrdenCompra($perfilSesion)) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'mensaje' => 'El perfil no tiene permiso para consultar precios del presupuesto.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $leerIdContexto = static function (string $campo): ?int {
                $valor = trim((string)($_POST[$campo] ?? ''));
                if (!preg_match('/^[1-9]\d*$/D', $valor)) return null;
                $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                return $id === false ? null : (int)$id;
            };
            $tipo = is_string($_POST['tipo'] ?? null) ? trim((string)$_POST['tipo']) : '';
            $idCatalogo = $leerIdContexto('id_catalogo');
            if ($idCatalogo === null) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'mensaje' => 'El identificador de catalogo debe ser un entero positivo.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($funcion === 'obtenerContextoPrecioPresupuesto') {
                $idPresupuesto = $leerIdContexto('id_presupuesto');
                $idLinea = $leerIdContexto('id_linea');
                if ($idPresupuesto === null || $idLinea === null) {
                    http_response_code(400);
                    echo json_encode(['ok' => false, 'mensaje' => 'Los identificadores deben ser enteros positivos.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $resultado = obtenerContextoPrecioPresupuesto($tipo, $idPresupuesto, $idLinea, $idCatalogo);
            } else {
                $resultado = obtenerContextoPrecioCatalogoPresupuestoDinamico($tipo, $idCatalogo);
            }
            $httpStatus = isset($resultado['http_status']) ? (int)$resultado['http_status'] : 200;
            unset($resultado['http_status']);
            http_response_code($httpStatus);
            echo json_encode($resultado, JSON_UNESCAPED_UNICODE);
            exit;

        case 'confirmarPrecioPresupuesto':
            $idUsuarioSesion = isset($_SESSION['usuario']['id_usuario'])
                ? (int)$_SESSION['usuario']['id_usuario']
                : 0;
            $perfilSesion = obtenerPerfilUsuarioSolicitudPresupuesto();

            if ($idUsuarioSesion <= 0 || $perfilSesion === '') {
                http_response_code(401);
                echo json_encode([
                    'ok' => false,
                    'mensaje' => 'No hay sesion de usuario activa.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!perfilPuedeVerSeguimientoCompletoOrdenCompra($perfilSesion)) {
                http_response_code(403);
                echo json_encode([
                    'ok' => false,
                    'mensaje' => 'El perfil no tiene permiso para confirmar precios del presupuesto.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $leerEnteroPositivo = static function (string $campo): ?int {
                $valor = $_POST[$campo] ?? null;
                if (!is_string($valor) && !is_int($valor)) {
                    return null;
                }
                $valor = trim((string)$valor);
                if (!preg_match('/^[1-9]\d*$/D', $valor)) {
                    return null;
                }
                $entero = filter_var($valor, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);

                return $entero === false ? null : (int)$entero;
            };

            $idPresupuesto = $leerEnteroPositivo('id_presupuesto');
            $idLinea = $leerEnteroPositivo('id_linea');
            $idCatalogo = $leerEnteroPositivo('id_catalogo');
            $tipo = is_string($_POST['tipo'] ?? null) ? trim((string)$_POST['tipo']) : '';
            $accionResolucion = is_string($_POST['accion_resolucion'] ?? null) ? trim((string)$_POST['accion_resolucion']) : '';
            $importe = $_POST['importe'] ?? null;

            if ($idPresupuesto === null || $idLinea === null || $idCatalogo === null) {
                http_response_code(400);
                echo json_encode([
                    'ok' => false,
                    'mensaje' => 'Los identificadores deben ser enteros positivos.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            try {
                $resultado = confirmarPrecioPresupuesto(
                    $tipo,
                    $idPresupuesto,
                    $idLinea,
                    $idCatalogo,
                    $accionResolucion,
                    $importe,
                    $_POST['precio_snapshot_esperado'] ?? null,
                    $_POST['fecha_snapshot_esperada'] ?? null,
                    $_POST['precio_catalogo_esperado'] ?? null,
                    $_POST['fecha_catalogo_esperada'] ?? null
                );
            } catch (Throwable $e) {
                error_log('confirmarPrecioPresupuesto controller: ' . $e->getMessage());
                http_response_code(500);
                echo json_encode([
                    'ok' => false,
                    'mensaje' => 'No se pudo confirmar la vigencia del precio.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $httpStatus = isset($resultado['http_status']) ? (int)$resultado['http_status'] : 200;
            unset($resultado['http_status']);
            http_response_code($httpStatus);
            echo json_encode($resultado, JSON_UNESCAPED_UNICODE);
            exit;

        case 'confirmarPrecioCatalogoPresupuestoDinamico':
            $idUsuarioSesion = isset($_SESSION['usuario']['id_usuario'])
                ? (int)$_SESSION['usuario']['id_usuario']
                : 0;
            $perfilSesion = obtenerPerfilUsuarioSolicitudPresupuesto();

            if ($idUsuarioSesion <= 0 || $perfilSesion === '') {
                http_response_code(401);
                echo json_encode([
                    'ok' => false,
                    'mensaje' => 'No hay sesion de usuario activa.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!perfilPuedeVerSeguimientoCompletoOrdenCompra($perfilSesion)) {
                http_response_code(403);
                echo json_encode([
                    'ok' => false,
                    'mensaje' => 'El perfil no tiene permiso para confirmar precios del presupuesto.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $valorIdCatalogo = $_POST['id_catalogo'] ?? null;
            if (!is_string($valorIdCatalogo) && !is_int($valorIdCatalogo)) {
                $idCatalogo = null;
            } else {
                $valorIdCatalogo = trim((string)$valorIdCatalogo);
                $idCatalogo = preg_match('/^[1-9]\d*$/D', $valorIdCatalogo)
                    ? filter_var($valorIdCatalogo, FILTER_VALIDATE_INT, [
                        'options' => ['min_range' => 1],
                    ])
                    : null;
            }

            $tipo = is_string($_POST['tipo'] ?? null) ? trim((string)$_POST['tipo']) : '';
            $accionResolucion = is_string($_POST['accion_resolucion'] ?? null) ? trim((string)$_POST['accion_resolucion']) : '';
            $importe = $_POST['importe'] ?? null;

            if ($idCatalogo === null || $idCatalogo === false) {
                http_response_code(400);
                echo json_encode([
                    'ok' => false,
                    'mensaje' => 'El identificador de catalogo debe ser un entero positivo.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            try {
                $resultado = confirmarPrecioCatalogoPresupuestoDinamico(
                    $tipo,
                    (int)$idCatalogo,
                    $accionResolucion,
                    $importe,
                    $_POST['precio_catalogo_esperado'] ?? null,
                    $_POST['fecha_catalogo_esperada'] ?? null
                );
            } catch (Throwable $e) {
                error_log('confirmarPrecioCatalogoPresupuestoDinamico controller: ' . $e->getMessage());
                http_response_code(500);
                echo json_encode([
                    'ok' => false,
                    'mensaje' => 'No se pudo confirmar la vigencia del precio.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $httpStatus = isset($resultado['http_status']) ? (int)$resultado['http_status'] : 200;
            unset($resultado['http_status']);
            http_response_code($httpStatus);
            echo json_encode($resultado, JSON_UNESCAPED_UNICODE);
            exit;

        case 'listar_tareas_archivadas':
            // === NUEVO: listado de plantillas ===
            require_once $BASE . '/../04-modelo/tareasArchivadasListarModel.php';
            $q    = isset($_POST['q']) ? (string)$_POST['q'] : '';
            $page = isset($_POST['page']) ? max(1, (int)$_POST['page']) : 1;
            $per  = isset($_POST['per_page']) ? max(1, min(100, (int)$_POST['per_page'])) : 20;

            try {
                $out = listarTareasArchivadas($q, $page, $per);
                echo json_encode($out, JSON_UNESCAPED_UNICODE);
            } catch (Throwable $e) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            }
            exit;

        case 'guardar_tarea_archivada':
            // --- Rama nueva: guardar tarea como plantilla ---
            $raw = $_POST['data_json'] ?? '';
            if ($raw === '') {
                echo json_encode(['ok' => false, 'msg' => 'Falta data_json'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                echo json_encode(['ok' => false, 'msg' => 'JSON inv�lido'], JSON_UNESCAPED_UNICODE);
                exit;
            }
    
            require_once $BASE . '/../04-modelo/tareasArchivadasGuardarModel.php';
            try {
                $res = guardarTareaArchivada($data);
                echo json_encode($res, JSON_UNESCAPED_UNICODE);
            } catch (Throwable $e) {
                http_response_code(500);
                echo json_encode(['ok' => false, 'msg' => 'Excepci�n', 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            }
            exit;

            case 'obtener_tarea_archivada':
                require_once $BASE . '/../04-modelo/tareasArchivadasObtenerModel.php';
                $id = isset($_POST['id_arch_tarea']) ? (int)$_POST['id_arch_tarea'] : 0;
                if ($id <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'id_arch_tarea inv�lido'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                try {
                    $out = obtenerTareaArchivada($id);
                    echo json_encode($out, JSON_UNESCAPED_UNICODE);
                } catch (Throwable $e) {
                    http_response_code(500);
                    echo json_encode(['ok' => false, 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
                }
                exit;
                       
            case 'guardarPresupuesto':
                // >>>> de aqu� para abajo sigue tu flujo existente de guardar presupuesto <<<<
                break;
        
            case 'registrarIntervencionPresupuesto':
                $idPresupuesto = isset($_POST['id_presupuesto']) ? (int)$_POST['id_presupuesto'] : 0;
                $idPrevisita = isset($_POST['id_previsita']) ? (int)$_POST['id_previsita'] : 0;
                $accionIntervencion = isset($_POST['accion_intervencion']) ? (string)$_POST['accion_intervencion'] : '';
                $idUsuario = obtenerIdUsuarioSolicitudPresupuesto();

                if ($idUsuario <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'No hay sesi�n de usuario activa.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                if ($idUsuario <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'No hay sesi�n de usuario activa.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                echo json_encode(
                    registrarIntervencionPresupuesto($idPresupuesto, $idPrevisita, $idUsuario, $accionIntervencion),
                    JSON_UNESCAPED_UNICODE
                );
                exit;

            case 'emitirDocumentoPresupuesto':
                $idPresupuesto = isset($_POST['id_presupuesto']) ? (int)$_POST['id_presupuesto'] : 0;
                $idPrevisita = isset($_POST['id_previsita']) ? (int)$_POST['id_previsita'] : 0;
                $nombreArchivo = isset($_POST['nombre_archivo']) ? trim((string)$_POST['nombre_archivo']) : '';
                $idUsuario = obtenerIdUsuarioSolicitudPresupuesto();
                $archivoPdf = $_FILES['documento_pdf'] ?? null;

                $bloqueoWorkflowPrevisita = obtenerBloqueoWorkflowPrevisitaPorId($idPrevisita);
                if (!empty($bloqueoWorkflowPrevisita['bloquea_avance'])) {
                    echo json_encode([
                        'ok' => false,
                        'msg' => $bloqueoWorkflowPrevisita['mensaje'] ?: mensajeBloqueoWorkflowPrevisita($bloqueoWorkflowPrevisita['estado'] ?? ''),
                    ], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                $bloqueoEdicion = obtenerBloqueoEdicionComercialPresupuestoPorPrevisita(
                    $idPrevisita,
                    $idPresupuesto > 0 ? $idPresupuesto : null
                );
                if (!empty($bloqueoEdicion['bloqueado'])) {
                    echo json_encode([
                        'ok' => false,
                        'msg' => $bloqueoEdicion['mensaje'] ?: mensajeBloqueoEdicionComercialPresupuesto($bloqueoEdicion['estado'] ?? ''),
                    ], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                if ($idUsuario <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'No hay sesi�n de usuario activa.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                if ($idPresupuesto <= 0 || $idPrevisita <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'Faltan datos para emitir el documento.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                if (!is_array($archivoPdf)) {
                    echo json_encode(['ok' => false, 'msg' => 'No se recibi� el archivo PDF emitido.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                $resultadoEmision = emitirDocumentoPresupuesto(
                    $idPresupuesto,
                    $idPrevisita,
                    $idUsuario,
                    $archivoPdf,
                    $nombreArchivo
                );

                if (!empty($resultadoEmision['ok'])) {
                    $registroIntervencion = registrarIntervencionPresupuesto(
                        $idPresupuesto,
                        $idPrevisita,
                        $idUsuario,
                        'emitir'
                    );

                    if (!empty($registroIntervencion['ok']) && isset($registroIntervencion['intervino'])) {
                        $resultadoEmision['intervino'] = $registroIntervencion['intervino'];
                    }

                    $rutaArchivo = ltrim((string)($resultadoEmision['ruta_archivo'] ?? ''), '/');
                    $resultadoEmision['url_publica'] = $rutaArchivo !== ''
                        ? ('../' . $rutaArchivo)
                        : '';
                }

                echo json_encode($resultadoEmision, JSON_UNESCAPED_UNICODE);
                exit;

            case 'listarDocumentosEmitidosPresupuesto':
                $idPrevisita = isset($_POST['id_previsita']) ? (int)$_POST['id_previsita'] : 0;
                $idPresupuesto = isset($_POST['id_presupuesto']) ? (int)$_POST['id_presupuesto'] : 0;

                if ($idPrevisita <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'Pre-visita inv�lida.', 'items' => []], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                $documentos = listarDocumentosEmitidosPresupuesto(
                    $idPrevisita,
                    $idPresupuesto > 0 ? $idPresupuesto : null
                );

                foreach ($documentos as &$documento) {
                    $rutaArchivo = ltrim((string)($documento['ruta_archivo'] ?? ''), '/');
                    $archivoDisponible = !empty($documento['archivo_disponible']);
                    $documento['url_publica'] = ($archivoDisponible && $rutaArchivo !== '')
                        ? ('../' . $rutaArchivo)
                        : '';
                }
                unset($documento);

                echo json_encode([
                    'ok' => true,
                    'items' => $documentos,
                    'total' => count($documentos),
                ], JSON_UNESCAPED_UNICODE);
                exit;

            case 'obtenerContextoEnvioDocumentoEmitidoPresupuesto':
                $idDocumentoEmitido = isset($_POST['id_documento_emitido']) ? (int)$_POST['id_documento_emitido'] : 0;
                echo json_encode(
                    obtenerContextoEnvioDocumentoEmitidoPresupuesto($idDocumentoEmitido),
                    JSON_UNESCAPED_UNICODE
                );
                exit;

            case 'enviarDocumentoEmitidoPresupuesto':
                $idUsuario = obtenerIdUsuarioSolicitudPresupuesto();
                if ($idUsuario <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'No hay sesión de usuario activa.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                echo json_encode(
                    procesarEnvioDocumentoEmitidoPresupuestoModoActivo(
                        $_POST,
                        $idUsuario,
                        $_FILES['adjuntos_adicionales'] ?? []
                    ),
                    JSON_UNESCAPED_UNICODE
                );
                exit;

            case 'obtenerHistorialComercialPresupuesto':
                $idPrevisita = isset($_POST['id_previsita']) ? (int)$_POST['id_previsita'] : 0;
                $idPresupuesto = isset($_POST['id_presupuesto']) ? (int)$_POST['id_presupuesto'] : 0;

                echo json_encode(
                    enriquecerRespuestaHistorialComercialPresupuestoParaUsuario(
                        obtenerHistorialComercialPresupuesto(
                            $idPrevisita,
                            $idPresupuesto > 0 ? $idPresupuesto : null
                        )
                    ),
                    JSON_UNESCAPED_UNICODE
                );
                exit;

            case 'registrarEstadoComercialPresupuesto':
                $idUsuario = obtenerIdUsuarioSolicitudPresupuesto();
                if ($idUsuario <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'No hay sesion de usuario activa.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                $idPrevisita = isset($_POST['id_previsita']) ? (int)$_POST['id_previsita'] : 0;
                $idPresupuesto = isset($_POST['id_presupuesto']) ? (int)$_POST['id_presupuesto'] : 0;
                $accionComercial = isset($_POST['accion_comercial']) ? (string)$_POST['accion_comercial'] : '';
                $comentarios = isset($_POST['comentarios']) ? (string)$_POST['comentarios'] : '';

                echo json_encode(
                    enriquecerRespuestaHistorialComercialPresupuestoParaUsuario(
                        registrarEstadoComercialPresupuesto(
                            $idPrevisita,
                            $idUsuario,
                            $accionComercial,
                            $idPresupuesto > 0 ? $idPresupuesto : null,
                            $comentarios
                        ),
                        $idUsuario,
                        obtenerPerfilUsuarioSolicitudPresupuesto()
                    ),
                    JSON_UNESCAPED_UNICODE
                );
                exit;

            case 'registrarContactoComercialPresupuesto':
                $idUsuario = obtenerIdUsuarioSolicitudPresupuesto();
                if ($idUsuario <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'No hay sesion de usuario activa.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                $idPrevisita = isset($_POST['id_previsita']) ? (int)$_POST['id_previsita'] : 0;
                $idPresupuesto = isset($_POST['id_presupuesto']) ? (int)$_POST['id_presupuesto'] : 0;
                $accionContacto = isset($_POST['accion_comercial']) ? (string)$_POST['accion_comercial'] : '';
                $comentarios = isset($_POST['comentarios']) ? (string)$_POST['comentarios'] : '';

                echo json_encode(
                    enriquecerRespuestaHistorialComercialPresupuestoParaUsuario(
                        registrarContactoComercialPresupuesto(
                            $idPrevisita,
                            $idUsuario,
                            $accionContacto,
                            $idPresupuesto > 0 ? $idPresupuesto : null,
                            $comentarios
                        ),
                        $idUsuario,
                        obtenerPerfilUsuarioSolicitudPresupuesto()
                    ),
                    JSON_UNESCAPED_UNICODE
                );
                exit;

            case 'registrarReaperturaComercialPresupuesto':
                $idUsuario = obtenerIdUsuarioSolicitudPresupuesto();
                if ($idUsuario <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'No hay sesion de usuario activa.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                $idPrevisita = isset($_POST['id_previsita']) ? (int)$_POST['id_previsita'] : 0;
                $idPresupuesto = isset($_POST['id_presupuesto']) ? (int)$_POST['id_presupuesto'] : 0;
                $comentarios = isset($_POST['comentarios']) ? (string)$_POST['comentarios'] : '';

                echo json_encode(
                    enriquecerRespuestaHistorialComercialPresupuestoParaUsuario(
                        registrarReaperturaComercialPresupuesto(
                            $idPrevisita,
                            $idUsuario,
                            $idPresupuesto > 0 ? $idPresupuesto : null,
                            $comentarios
                        ),
                        $idUsuario,
                        obtenerPerfilUsuarioSolicitudPresupuesto()
                    ),
                    JSON_UNESCAPED_UNICODE
                );
                exit;

            case 'listarIntervencionesPresupuesto':
                $idPrevisita = isset($_POST['id_previsita']) ? (int)$_POST['id_previsita'] : 0;
                $idPresupuesto = isset($_POST['id_presupuesto']) ? (int)$_POST['id_presupuesto'] : 0;

                if ($idPrevisita <= 0) {
                    echo json_encode(['ok' => false, 'msg' => 'Pre-visita inválida.', 'items' => []], JSON_UNESCAPED_UNICODE);
                    exit;
                }

                $items = obtenerIntervencionesPresupuesto(
                    $idPrevisita,
                    $idPresupuesto > 0 ? $idPresupuesto : null
                );

                echo json_encode([
                    'ok' => true,
                    'items' => $items,
                    'total' => count($items),
                ], JSON_UNESCAPED_UNICODE);
                exit;

            case 'obtenerDashboardSeguimiento':
                // Panel de analitica (solo lectura). v2.1: acceso = modulo Seguimiento de obra (el Administrativo solo a los
                // Seguimientos de su bandeja); los importes solo para Administrador o superior (proyeccion por lista blanca).
                // El perfil se verifica contra la base en cada consulta; nunca se acepta uno enviado por el navegador.
                // La respuesta (exito o error) no se almacena en cache.
                header('Cache-Control: no-store, private');
                header('Pragma: no-cache');

                $idUsuarioDashboard = (int)($_SESSION['usuario']['id_usuario'] ?? 0);
                if ($idUsuarioDashboard <= 0) {
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'No hay sesion de usuario activa.'], 401);
                }

                $dbDashboard = null;
                $perfilDashboard = false;   // false = no verificable; null = usuario no activo
                try {
                    $dbDashboard = seguimientoAgentesAbrirConexion();
                    $perfilDashboard = obtenerPerfilEfectivoVerificadoSolicitudPresupuesto($dbDashboard, $idUsuarioDashboard);
                } catch (Throwable $eAccesoDashboard) {
                    error_log('obtenerDashboardSeguimiento (perfil): ' . $eAccesoDashboard->getMessage());
                }
                if ($perfilDashboard === false) {
                    if ($dbDashboard instanceof mysqli) {
                        mysqli_close($dbDashboard);
                    }
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'No se pudo verificar el permiso para consultar el Panel.'], 403);
                }
                if ($perfilDashboard === null || $perfilDashboard === '') {
                    mysqli_close($dbDashboard);
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'No hay sesion de usuario activa.'], 401);
                }
                if (!perfilPuedeVerPanelAnaliticaSeguimiento($perfilDashboard)) {
                    mysqli_close($dbDashboard);
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'El perfil no tiene permiso para consultar el Panel.'], 403);
                }

                $idPrevisitaDashboard = leerEnteroPositivoSolicitudPresupuesto('id_previsita');
                if ($idPrevisitaDashboard === null) {
                    mysqli_close($dbDashboard);
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'Seguimiento invalido.'], 422);
                }

                // Acceso al Seguimiento solicitado: el Administrativo solo consulta los de su bandeja (se responde como
                // inexistente para no revelar Seguimientos fuera de ella).
                $seguimientoAutorizadoDashboard = perfilPuedeConsultarSeguimientoEnPanelAnaliticaEnConexion($dbDashboard, $perfilDashboard, $idPrevisitaDashboard);
                mysqli_close($dbDashboard);
                if (!$seguimientoAutorizadoDashboard) {
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'No se encontro el seguimiento solicitado.'], 404);
                }

                try {
                    $datosDashboard = obtenerDatosDashboardSeguimiento($idPrevisitaDashboard);
                } catch (Throwable $eDashboard) {
                    error_log('obtenerDashboardSeguimiento: ' . $eDashboard->getMessage());
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'No se pudieron cargar los datos reales del Panel.'], 500);
                }

                if ($datosDashboard === null) {
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'No se encontro el seguimiento solicitado.'], 404);
                }

                // Permiso monetario independiente: solo Super Administrador y Administrador reciben `data` completo.
                $verImportesDashboard = perfilPuedeVerImportesPanelAnaliticaSeguimiento($perfilDashboard);
                if (!$verImportesDashboard) {
                    $datosDashboard = proyectarDashboardSeguimientoOperativo($datosDashboard);
                }

                responderJsonPresupuesto(['ok' => true, 'visibilidad_monetaria' => $verImportesDashboard, 'data' => $datosDashboard]);

            case 'seguimientoAgentesObtener':
            case 'seguimientoAgentesAsignar':
            case 'seguimientoAgentesQuitar':
                // v2.0 (modelo hibrido): asignacion manual de agentes de un Seguimiento (persistencia inmediata).
                // Perfil, estado de la OC, obra vinculada, agente y superposiciones se revalidan en el servidor
                // en cada operacion. Se recuperan las acciones de v1.7 (commit 732e86a) con vigencia y bloqueo por obra.
                [$idPrevisitaAgentes, $actorAgentes] = validarSolicitudAgentesSeguimiento();

                $idAgenteSolicitud = null;
                if ($funcion !== 'seguimientoAgentesObtener') {
                    $idAgenteSolicitud = leerEnteroPositivoSolicitudPresupuesto('id_usuario');
                    if ($idAgenteSolicitud === null) {
                        responderJsonPresupuesto(['ok' => false, 'msg' => 'Agente invalido.'], 422);
                    }
                }

                try {
                    if ($funcion === 'seguimientoAgentesAsignar') {
                        $resultadoAgentes = seguimientoAgentesAsignar($idPrevisitaAgentes, $idAgenteSolicitud, $actorAgentes);
                    } elseif ($funcion === 'seguimientoAgentesQuitar') {
                        $resultadoAgentes = seguimientoAgentesQuitar($idPrevisitaAgentes, $idAgenteSolicitud, $actorAgentes);
                    } else {
                        $resultadoAgentes = seguimientoAgentesObtener($idPrevisitaAgentes);
                    }
                } catch (Throwable $eAgentes) {
                    error_log($funcion . ': ' . $eAgentes->getMessage());
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'No se pudo completar la operacion con los agentes.'], 500);
                }

                if (empty($resultadoAgentes['ok'])) {
                    responderJsonPresupuesto(['ok' => false, 'msg' => (string)$resultadoAgentes['msg']], (int)$resultadoAgentes['status']);
                }

                responderJsonPresupuesto([
                    'ok' => true,
                    'msg' => (string)$resultadoAgentes['msg'],
                    'data' => $resultadoAgentes['data'],
                ]);

            case 'seguimientoObraObtener':
            case 'seguimientoObraAsignar':
            case 'seguimientoObraQuitar':
            case 'seguimientoObraActualizarFecha':
                // Asignacion de UNA obra a un Seguimiento (persistencia inmediata).
                // La sesion, el perfil y el identificador se validan antes de llamar al modelo.
                // seguimientoObraActualizarFecha: fecha de finalizacion opcional de la obra vinculada (vacia = borrar).
                [$idPrevisitaObra, $actorObra] = validarSolicitudAgentesSeguimiento();

                $idObraSolicitud = null;
                if ($funcion !== 'seguimientoObraObtener' && $funcion !== 'seguimientoObraActualizarFecha') {
                    $idObraSolicitud = leerEnteroPositivoSolicitudPresupuesto('id_obra');
                    if ($idObraSolicitud === null) {
                        responderJsonPresupuesto(['ok' => false, 'msg' => 'Obra invalida.'], 422);
                    }
                }

                // El borrado de la fecha es explicito (parametro presente y vacio). Sin el parametro no se hace nada.
                if ($funcion === 'seguimientoObraActualizarFecha' && !array_key_exists('fecha_finalizacion', $_POST)) {
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'Falta el parametro fecha_finalizacion.'], 422);
                }

                try {
                    if ($funcion === 'seguimientoObraAsignar') {
                        $resultadoObra = seguimientoObraAsignar($idPrevisitaObra, $idObraSolicitud, $actorObra);
                    } elseif ($funcion === 'seguimientoObraQuitar') {
                        $resultadoObra = seguimientoObraQuitar($idPrevisitaObra, $idObraSolicitud, $actorObra);
                    } elseif ($funcion === 'seguimientoObraActualizarFecha') {
                        // Cadena vacia = borrar la fecha; cualquier otro valor debe ser una fecha valida (lo valida el modelo).
                        $resultadoObra = seguimientoObraActualizarFechaFinalizacion(
                            $idPrevisitaObra,
                            $_POST['fecha_finalizacion'],
                            $actorObra
                        );
                    } else {
                        $resultadoObra = seguimientoObraObtener($idPrevisitaObra);
                    }
                } catch (Throwable $eObra) {
                    error_log($funcion . ': ' . $eObra->getMessage());
                    responderJsonPresupuesto(['ok' => false, 'msg' => 'No se pudo completar la operacion con la obra.'], 500);
                }

                if (empty($resultadoObra['ok'])) {
                    responderJsonPresupuesto(['ok' => false, 'msg' => (string)$resultadoObra['msg']], (int)$resultadoObra['status']);
                }

                responderJsonPresupuesto([
                    'ok' => true,
                    'msg' => (string)$resultadoObra['msg'],
                    'data' => $resultadoObra['data'],
                ]);

            default:
                throw new RuntimeException('Funcion no soportada: ' . $funcion);
    }
    

    // ---- Payload JSON
    $payloadJson = $_POST['payload'] ?? '';
    if ($payloadJson === '') {
        throw new RuntimeException('Payload vac�o');
    }

    $payload = json_decode($payloadJson, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Payload JSON inv�lido: ' . json_last_error_msg());
    }

// 2) Mapear archivos por tarea (acepta nombres con o sin [])
$archivosPorTarea = [];

foreach ($_FILES as $key => $fileBag) {
    // Matchea: fotos_tarea_12  o  fotos_tarea_12[]
    if (preg_match('/^fotos_tarea_([A-Za-z0-9_-]+)(?:\[\])?$/', $key, $m)) {
        $nro = (string)$m[1];

        // Normalizar a arrays paralelos
        $names = isset($fileBag['name']) ? (array)$fileBag['name'] : [];
        $types = isset($fileBag['type']) ? (array)$fileBag['type'] : [];
        $tmps  = isset($fileBag['tmp_name']) ? (array)$fileBag['tmp_name'] : [];
        $errs  = isset($fileBag['error']) ? (array)$fileBag['error'] : [];
        $sizes = isset($fileBag['size']) ? (array)$fileBag['size'] : [];

        $cnt = max(count($names), count($tmps), count($errs));
        for ($i = 0; $i < $cnt; $i++) {
            $err = $errs[$i] ?? UPLOAD_ERR_NO_FILE;
            if ($err !== UPLOAD_ERR_OK) continue;

            $archivosPorTarea[$nro][] = [
                'name'     => (string)($names[$i] ?? ''),
                'type'     => (string)($types[$i] ?? ''),
                'tmp_name' => (string)($tmps[$i] ?? ''),
                'error'    => (int)$err,
                'size'     => (int)($sizes[$i] ?? 0),
            ];
        }
    }
}

// 2.b) Mapear eliminadas por tarea (POST plano)
$eliminadasPorTarea = [];
foreach ($_POST as $key => $val) {
    // Acepta fotos_eliminadas_tarea_12  o  fotos_eliminadas_tarea_12[]
    if (preg_match('/^fotos_eliminadas_tarea_([A-Za-z0-9_-]+)(?:\[\])?$/', $key, $m)) {
        $nro = (string)$m[1];
        $arr = is_array($val) ? $val : [$val];
        $eliminadasPorTarea[$nro] = array_values(
            array_filter(
                array_map('strval', $arr),
                static fn($s) => $s !== ''
            )
        );
    }
}

// 3) Llamada al modelo
$idUsuario = obtenerIdUsuarioSolicitudPresupuesto();
$resultado = guardarPresupuesto($payload, $archivosPorTarea, $eliminadasPorTarea, $idUsuario > 0 ? $idUsuario : null);

    if (empty($resultado['ok']) && isset($resultado['http_status'])) {
        $httpStatusGuardar = (int)$resultado['http_status'];
        if ($httpStatusGuardar >= 400 && $httpStatusGuardar <= 599) {
            http_response_code($httpStatusGuardar);
        }
        unset($resultado['http_status']);
    }

    if (!empty($resultado['ok'])) {
        $idPresupuestoGuardado = isset($resultado['id_presupuesto']) ? (int)$resultado['id_presupuesto'] : 0;
        $idPrevisitaGuardada = isset($payload['id_previsita']) ? (int)$payload['id_previsita'] : 0;
        if ($idPresupuestoGuardado > 0 && $idPrevisitaGuardada > 0 && $idUsuario > 0) {
            $registroIntervencion = registrarIntervencionPresupuesto(
                $idPresupuestoGuardado,
                $idPrevisitaGuardada,
                $idUsuario,
                'guardar'
            );

            if (!empty($registroIntervencion['ok']) && isset($registroIntervencion['intervino'])) {
                $resultado['intervino'] = $registroIntervencion['intervino'];
            }
        }
    }

    echo json_encode($resultado, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
