# AdminTech
Aplicacion web interna en PHP para gestion operativa y comercial. Por la estructura actual del sistema y los modulos visibles en el panel, cubre al menos administracion de usuarios/agentes, clientes, materiales, presupuestos, obras, novedades y seguimiento de obra.

Este README deja contexto tecnico util para mantenimiento y onboarding. La version anterior era la plantilla default de GitLab y no reflejaba el estado real del proyecto.

## Stack

- PHP 8.1 sobre Apache
- MySQL 5.7
- Frontend server-rendered con PHP, jQuery, Bootstrap/AdminLTE y plugins JS locales
- Docker Compose para entorno local
- Composer presente para dependencias PHP

## Modulos funcionales detectados

- Login y panel principal
- Agentes / personal
- Novedades
- Clientes
- Seguimiento de obra / previsitas
- Materiales
- Obras
- Presupuestos
- AEO
- Jornales
- Configuracion de mails de presupuestos

## Estructura del repositorio

- `00-config/`: configuracion de entorno y conexion a base de datos.
- `01-views/`: pantallas PHP renderizadas del sistema.
- `03-controller/`: controladores y endpoints que reciben formularios y acciones.
- `04-modelo/`: consultas y operaciones de datos por modulo.
- `05-plugins/`: librerias frontend locales vendorizadas.
- `06-funciones_php/`: helpers y funciones compartidas de PHP.
- `07-funciones_js/`: helpers y acciones de frontend por modulo.
- `09-adjuntos/`: adjuntos y archivos auxiliares del sistema.
- `10-clases/`: clases PHP compartidas, por ejemplo auditoria.
- `11-migraciones_sql/`: migraciones versionadas de base de datos.
- `12-scripts_operativos_sql/`: scripts SQL manuales u operativos; revisar antes de ejecutar.
- `dist/`: assets estaticos del panel.
- `docker-local/`: entorno Docker local.
- `uploads/`: archivos subidos por usuarios o procesos.
- `log/`: respaldos, logs y archivos operativos locales.

## Rutas de archivos operativos

- PDFs emitidos de presupuesto: `uploads/presupuestos/{id_presupuesto}/emisiones/`.
- PDFs respaldatorios de OC: `uploads/presupuestos/{id_presupuesto}/ordenes_compra/`.
- Fotos cargadas en la visita: `uploads/visitas/{YYYYMMDD}/`.
- Fotos cargadas dentro del presupuesto: `uploads/presupuestos/{id_presupuesto}/t{nro_tarea}/`.
- Adjuntos legacy de pre-visita o documento fuente: `09-adjuntos/previsita/`.
- Adjuntos multiples de pre-visita: `09-adjuntos/previsita/{id_previsita}/`.

Referencias de implementacion:

- `04-modelo/presupuestoDocumentosEmitidosModel.php` arma la ruta de emision como base de presupuesto + `/emisiones`.
- `04-modelo/presupuestoGeneradoModel.php` guarda fotos del presupuesto por tarea dentro de `t1`, `t2`, etc.
- `04-modelo/presupuestoGeneradoModel.php` tambien sanea el HTML permitido del detalle de tarea antes de persistirlo; hoy solo admite formato basico como negrita, cursiva, subrayado y listas.
- `04-modelo/visitaModel.php`, `06-funciones_php/guardar_visita.php`, `07-funciones_js/accordionVisita.js` y `04-modelo/presupuestoGeneradoModel.php` mantienen coordinado el orden de materiales y mano de obra entre visita y presupuesto mediante la columna `orden`. El presupuesto debe renderizar y persistir los items en el mismo orden visual de la visita, y la mano de obra debe calcular jornales como `operarios x dias` tanto en frontend como en backend.
- `04-modelo/presupuestoIntervencionesModel.php` usa el ultimo `estado_resultante` del historial comercial como fallback del estado visible del modal cuando el presupuesto todavia no tiene persistido un estado comercial activo en sus columnas propias.
- `04-modelo/presupuestosModel.php` y `04-modelo/presupuestoIntervencionesModel.php` tambien usan el ultimo `estado_resultante` del historial comercial del modo activo como fallback para la columna `Presupuesto` del listado de seguimiento, de modo que la grilla refleje `Recibido`, `Resolicitado`, `Aprobado`, `Rechazado`, `Cancelado` y, despues de `Reabrir`, el ultimo estado restaurado en lugar de mostrar la accion `Reabierto`.
- `04-modelo/presupuestoIntervencionesModel.php` persiste y lee `comentarios` del historial comercial cuando la columna existe; para filas historicas de accion `Enviado` que hayan quedado sin comentario persistido, recompone el texto en lectura desde `presupuesto_documentos_emitidos_envios` usando `para_email` y `cco`, y sigue excluyendo las CCO configuradas por defecto.
- `04-modelo/presupuestoIntervencionesModel.php` incorpora la accion `Reabrir` sin crear un estado nuevo: cuando el circuito actual esta en `Cancelado` o `Rechazado`, un usuario autorizado puede registrar `reabierto` y restaurar el ultimo estado comercial no terminal previo (`Enviado`, `Recibido` o `Resolicitado`). Los perfiles habilitados por defecto son `Super Administrador` y `Administrador`, y existe una whitelist adicional editable en `idsUsuariosPermitidosReaperturaHistorialComercialPresupuesto()`.
- `04-modelo/presupuestoComercialLockModel.php` centraliza la regla de bloqueo comercial del seguimiento: `Resolicitado` sigue permitiendo edicion, mientras que `Aprobado`, `Rechazado` y `Cancelado` bloquean la edicion, el guardado y la generacion de documento de visita/presupuesto. La accion `Reabrir` levanta ese bloqueo al restaurar el ultimo estado comercial no terminal.
- `04-modelo/previsitaWorkflowModel.php` centraliza el workflow operativo de la pre-visita: solo `Programada`, `Reprogramada` y `Vencida` permiten editar la pre-visita; `Ejecutada` la deja en solo lectura y habilita la visita; `Cancelada` deja la pre-visita en solo lectura y corta cualquier avance adicional de visita/presupuesto/documento.
- `04-modelo/previsitaDocumentosModel.php` centraliza los adjuntos multiples de la pre-visita: valida tipos (`pdf`, `doc`, `docx`, `xls`, `xlsx`, `txt`, `jpg`, `jpeg`, `png`), guarda nuevos archivos por pre-visita dentro de `09-adjuntos/previsita/{id_previsita}/`, permite borrar adjuntos existentes y mantiene `previsitas.doc_previsita` sincronizado como fallback con el ultimo documento disponible.
- Ese mismo fallback legacy de `previsitas.doc_previsita` solo debe mostrarse si no duplica un adjunto ya presente en `previsita_documentos`; la deduplicacion compara ruta y nombre de archivo para evitar que el mismo documento aparezca dos veces cuando la tabla nueva y la columna legacy apuntan al mismo adjunto.
- `01-views/seguimiento_form.php` y `04-modelo/presupuestosGuardarModel.php` dejan el bloque `Documentos` como la unica edicion habilitada en etapas avanzadas del seguimiento: aun cuando la pre-visita ya este `Ejecutada` o el resto del flujo quede en solo lectura, se pueden agregar o quitar adjuntos desde `Guardar documentos`, mientras que el backend ignora cualquier intento de modificar otros campos cuando llega en modo `solo_documentos`.
- `04-modelo/schemaIntrospectionModel.php` expone `tabla_existe()` y `columna_existe()` como helpers compartidos para que el lock comercial y los flujos de guardado/listado no dependan del orden en que se incluyen otros modelos.
- `04-modelo/ordenCompraWorkflowModel.php` centraliza el circuito OC dentro de seguimiento: perfiles con seguimiento completo (`Super Administrador`, `Administrador`, `Tecnico`, `Tecnico Administrativo`), perfil `Administrativo` como acceso solo OC cuando el circuito esta habilitado, edicion de OC para perfiles administrativos y estado calculado `no_habilitada`/`pendiente` desde el estado comercial `APROBADO`. Cuando no existe OC activa, el listado no inventa numero ni estados cargados: muestra `OC Pendiente` si el presupuesto esta aprobado y `No habilitada` en el resto.
- `03-controller/presupuestos_guardar.php`, `04-modelo/presupuestoGeneradoModel.php`, `04-modelo/visitaModel.php` y `04-modelo/visitaPresupuestoEventoModel.php` implementan el comando backend `generarPresupuestoDesdeVisita`: requiere sesion autenticada, usa el perfil de seguimiento completo, construye el primer `Borrador` desde la visita persistida, serializa por advisory lock MySQL sobre `id_previsita`, y confirma atomicamente el presupuesto junto con el evento `VISITA_CONGELADA_POR_GENERACION_PRESUPUESTO` de origen `GENERACION`.
- `01-views/seguimiento_form.php` expone `VISITA_CONGELADA_POR_PRESUPUESTO` desde `visita_presupuesto_eventos` y `07-funciones_js/accordionVisita.js` limita el congelamiento visual exclusivamente a Visita: el boton `Generar Presupuesto` llama al comando backend, no envia snapshot del navegador y converge por recarga al Presupuesto persistido antes de dejar la Visita en solo consulta.
- `11-migraciones_sql/2026-09-30-A_repara_congelamiento_visita_835.sql` repara de forma puntual e idempotente el evento de congelamiento faltante para la relacion confirmada entre Pre-visita `835` y Presupuesto `326`; no modifica la cabecera del Presupuesto ni actua si esa relacion exacta no existe.
- `03-controller/presupuestosController.php` y `07-funciones_js/presupuestosAcciones.js` mantienen sincronizada la columna `Orden de compra` del listado: al registrar un estado comercial desde el historial se recarga la grilla por el circuito AJAX existente para que `APROBADO` sin OC pase a `OC Pendiente` sin refresh manual. El perfil `Administrativo` no recibe acciones tecnicas de visita/presupuesto, pero si consulta, edicion de pre-visita y un icono propio de gestion OC que abre `seguimiento_form.php`. `Administrador` y `Super Administrador` conservan todas las acciones del seguimiento normal y suman un icono OC en la columna Acciones cuando la OC esta habilitada o tiene estado real activo, usando `seguimiento_form.php?acci=e&id={id_previsita}&oc=1#collapse4_OC`.
- `01-views/panel.php` y `01-views/layout/navbar_layout.php` muestran `Seguimiento de obra` al perfil `Administrativo` cuando existe al menos una OC habilitada para su bandeja, sea pendiente o ya cargada/observada. En el panel principal, el modulo conserva el titulo `Seguimiento de obra` y el icono de seguimiento; para ese perfil, el badge de pendientes calculado con `contarOrdenesCompraPendientes()` solo se muestra cuando el valor es mayor a cero. Los perfiles tecnicos y administradores conservan los contadores tecnicos de vencidas/programadas/reprogramadas y suman el badge `OC Pend.` cuando existen OC pendientes.
- Para el perfil `Administrativo`, el acceso rapido de cabecera puede mantener la referencia visual a OC, pero el panel de modulos no muta el boton de `Seguimiento de obra`. Al ingresar, `01-views/seguimiento_de_obra_listado.php` usa la pantalla como bandeja administrativa con titulo `Previsita & OC | Listado`; otros perfiles conservan `Seguimiento de obra`.
- `01-views/seguimiento_de_obra_listado.php` usa el listado `Previsita & OC | Listado` como bandeja para `Administrativo`: oculta los filtros tecnicos de visita/presupuesto, muestra `Agregar` para cargar una pre-visita, mantiene filtros de tiempo y arranca en `30 dias`. El universo inicial combina OC pendientes y pre-visitas operables (`Programada`, `Reprogramada`, `Vencida`), ordenando primero OC pendientes y despues pre-visitas. Los filtros administrativos `Pendientes`, `Cargadas`, `Todas OC` y `Previsita` se aplican server-side combinados con el rango temporal; `Pendientes` equivale a presupuestos `APROBADO` con estado calculado `OC Pendiente`, `Cargadas` no inventa datos, `Todas OC` no muestra `No habilitada` y `Previsita` limita la bandeja a pre-visitas operables. En Acciones, `Administrativo` ve solo consulta, edicion de pre-visita y acceso OC; los bloques tecnicos del formulario quedan fuera de su interfaz.
- Para `Tecnico`, `Tecnico Administrativo`, `Administrador` y `Super Administrador`, los filtros `Pendientes`/`Cargadas`/`Todas OC` de la columna OC se muestran como filtros adicionales opcionales sobre el listado normal de seguimiento: no tienen valor activo por defecto, no cambian el rango inicial ni la base temporal tecnica, y se limpian con `Sin filtro OC`.
- Los rangos de tiempo de la bandeja administrativa `Previsita & OC` se aplican sobre el universo mixto: pre-visitas por `previsitas.log_alta` y OC por la fecha de aprobacion comercial disponible, con respaldo en `previsitas.log_alta` si no hay historial. La carga inicial mantiene activos `Pendientes`, `Previsita` y `30 dias`.
- Paso 2 de OC agrega la persistencia base sin UI: `11-migraciones_sql/2026-05-09-A_ordenes_compra.sql` crea `ordenes_compra` para datos principales, comerciales, entrega, facturacion, seguridad, metadatos PDF y auditoria, sin tabla de items ni endpoint de carga. `04-modelo/ordenCompraModel.php` centraliza lecturas reales de OC y define OC activa como estado `cargada` u `observada`; `anulada` no cuenta como activa, por lo que un presupuesto `APROBADO` con solo OC anuladas vuelve a calcularse como `OC Pendiente`.
- Paso 3 de OC agrega backend JSON sin UI final en `03-controller/ordenesCompraController.php`: acciones `obtener_orden_compra`, `guardar_orden_compra`, `actualizar_orden_compra` y `cambiar_estado_orden_compra`. La escritura queda restringida a `Administrativo`, `Administrador` y `Super Administrador`; `Tecnico` y `Tecnico Administrativo` solo consultan. El alta exige presupuesto `APROBADO`, bloquea una segunda OC activa por presupuesto, persiste solo estados `cargada`/`observada`/`anulada` y deja la obligatoriedad del PDF para el paso de carga de archivo.
- Paso 4 de OC convierte el acordeon `collapse4_OC` de `01-views/seguimiento_form.php` en formulario real conectado al backend de Paso 3: carga datos con `obtener_orden_compra`, crea con `guardar_orden_compra`, actualiza con `actualizar_orden_compra` y permite marcar `observada`/`anulada` con `cambiar_estado_orden_compra`. El formulario queda editable solo para `Administrativo`, `Administrador` y `Super Administrador`; los perfiles tecnicos lo consultan en solo lectura.
- Los botones operativos del acordeon OC (`Guardar OC`, `Marcar observada`, `Anular OC` y `Volver`) viven dentro del cuerpo del propio acordeon, al pie del formulario, siguiendo el patron visual del resto de acordeones; la cabecera queda reservada para abrir/cerrar la seccion y mostrar el estado visual.
- La cabecera del acordeon OC muestra `Intervino` cuando existe una OC activa real, usando la auditoria minima de `ordenes_compra`: `id_usuario_alta`/`created_at` para `Cargar OC` y `id_usuario_modificacion`/`updated_at` para `Actualizar OC`; como no hay historial propio de OC todavia, el popover se limita a esos hitos disponibles.
- Cuando el acordeon OC recibe una OC activa real (`cargada` u `observada`), `01-views/seguimiento_form.php` pinta la cabecera de OC en verde, colapsa inicialmente `collapse4_OC` y habilita/expande el acordeon siguiente `Pedido de materiales`; si la OC vuelve a pendiente, anulada o no habilitada, el pedido de materiales queda oculto nuevamente.
- El acordeon OC solo se renderiza cuando el circuito ya esta habilitado para carga/consulta de OC; en etapa Pre-visita o con estado calculado `no_habilitada` permanece oculto completo, incluida la cabecera.
- El acordeon `Pedido de materiales` separa `Materiales presupuestados` desde las tareas del presupuesto generado (`presupuesto_tarea_material`) y `Materiales agregados` desde el alta manual con el mismo selector Select2 usado en Visita; esos adicionales se persisten en `materiales_visita` asociados a la previsita. El selector de alta manual excluye materiales ya presupuestados y materiales ya agregados. Ambas tablas muestran `Cantidad inicial` en verde y `Agregado` en rojo; la accion `+` por fila suma una unidad al material de esa misma fila en `Agregado`, y la accion `-` quita primero de `Agregado` y luego de `Cantidad inicial`, con limite cero y sin interactuar con el Select2. En `Materiales agregados`, el tachito quita la fila completa, compensa el saldo persistido y devuelve el material al Select2. Este acordeon lo ven y editan perfiles con seguimiento completo (`Tecnico`, `Tecnico Administrativo`, `Administrador`, `Super Administrador`), separado del permiso de edicion OC del perfil `Administrativo`. La vista no implementa todavia items OC, historial propio ni una tabla formal nueva de pedido de materiales.

### Panel de analítica v1.7

- El Panel de Seguimiento consulta datos reales desde la columna `Acciones`. La v1.7 incorpora el desglose de jornales utilizados por agente, el resumen de jornales presupuestados, utilizados, disponibles y excedidos, y el porcentaje de consumo cuando el presupuesto incluye jornales. Conserva el detalle presupuestado por tarea y el cálculo de Materiales y autorizaciones.
- Los jornales presupuestados se suman como personas × días de las líneas de mano de obra incluidas en el total del presupuesto vigente. El saldo es la diferencia positiva entre lo presupuestado y lo utilizado. El excedente es la diferencia positiva en el sentido inverso.
- La imputación usa las asignaciones vigentes de obra y agentes para todo el período. La primera OC histórica fija el inicio, incluso si fue anulada o reemplazada. El período incluye ambos extremos y termina en la fecha de finalización efectiva o, cuando el campo está vacío, en la fecha actual.
- El cálculo deduplica novedades y fichajes, consulta el multiplicador vigente de cada código laboral y distribuye el equivalente de la jornada según el tiempo de fichaje válido en cada obra efectiva. El taller queda excluido. La coincidencia de obra, agente y fecha en los períodos de dos Seguimientos deja la jornada pendiente para evitar la doble imputación.
- El Panel muestra los pendientes por motivo e indica si se pueden cuantificar o si su valor es indeterminado. Entre los motivos figuran los fichajes faltantes, incompletos, inválidos o superpuestos, los cruces nocturnos sin resolución y las novedades contradictorias o sin multiplicador válido. Los pendientes se excluyen del consumo, el saldo y la valorización. Si faltan datos para calcular el consumo, el Panel lo indica como no disponible.
- El importe de mano de obra es la suma de los subtotales históricos de las líneas incluidas. El valor promedio ponderado surge de dividir ese importe por los jornales presupuestados. El saldo y el excedente monetarios usan esa relación con la precisión del cálculo, antes de redondear los resultados para mostrarlos. Son estimaciones a precios históricos del presupuesto. La valorización requiere un importe histórico válido y una cantidad presupuestada positiva.
- La fecha de finalización se edita con teclado o calendario sobre la obra vinculada. El servidor exige el parámetro `fecha_finalizacion`, valida que una fecha informada esté entre la primera OC histórica y hoy, y audita los cambios. Enviar el campo vacío borra la fecha de forma explícita.
- Los perfiles autorizados pueden consultar y quitar asignaciones existentes y editar la fecha de una obra vinculada aunque la OC no esté cargada. Las nuevas asignaciones requieren una OC en estado `cargada`. Los iconos de obra y agentes se actualizan de forma dinámica e independiente.
- El selector y el alta excluyen a `Super Administrador`, `Administrador` y `Administrativo` como candidatos a nuevas asignaciones de agentes. Operarios, Técnicos Administrativos y otros usuarios activos admitidos conservan su elegibilidad. La restricción se aplica al alta.
- La migración [`2026-12-09-C_seguimiento_obras_fecha_finalizacion.sql`](11-migraciones_sql/2026-12-09-C_seguimiento_obras_fecha_finalizacion.sql) agrega `seguimiento_obras.fecha_finalizacion` como fecha opcional. Es aditiva e idempotente en MySQL 5.7 y requiere las migraciones A (agentes) y B (obras).
- Las validaciones aprobadas incluyen pruebas matemáticas de imputación y valorización, reconstrucción independiente con datos reales, validación funcional y visual por el usuario, reconciliación de auditorías y regresión sobre 93 Seguimientos. Se verificaron las correcciones H1–H4 y la restricción de perfiles. H4 se validó con pruebas aisladas. D7 se validó con fixtures, sin un escenario de conflicto persistido.
- Queda pendiente la confirmación definitiva del identificador del taller en producción. **ADMINTECH — Seguridad integral** continúa como requerimiento independiente por la deuda técnica identificada.
- **ADMINTECH — Normalización integral de codificación UTF-8.** Requerimiento independiente pendiente. Se detectaron datos almacenados con codificación incorrecta y conexiones PHP con distintos juegos de caracteres. Se mantiene fuera del alcance de la v1.7.

### Panel de analítica v1.8

- Vincular la obra y, cuando corresponda, informar la fecha de finalización es suficiente para consultar los jornales. Cada apertura del Panel identifica a los agentes mediante fichajes de AEO no eliminados en esa obra y dentro del período. Los perfiles y estados actuales de usuario no filtran el trabajo histórico.
- La evidencia se evalúa por agente y fecha. Se leen los fichajes de todas las obras de los agentes identificados y se excluye el taller del cálculo y del reparto. Los días adyacentes permiten detectar cruces de medianoche. Las novedades de la jornada, incluidas las no laborales, permiten detectar contradicciones. Se conservan los multiplicadores dinámicos, la deduplicación y el reparto por segundos cuando intervienen varias obras efectivas.
- Los pendientes requieren un fichaje en la obra vinculada, incluso si la marca tiene hora o estado inválidos. Las jornadas sin fichaje en esa obra quedan fuera del Seguimiento. El desglose muestra agentes con consumo imputado o pendientes respaldados por evidencia. La ausencia de fichajes relevantes deja el consumo no disponible. Si existen fichajes y la consulta concluye sin consumo ni pendientes, el Panel informa cero y muestra el motivo. Un fallo de consulta se informa como error.
- Cuando dos Seguimientos de la misma obra incluyen una jornada que se podría imputar, queda pendiente en ambos. Se identifican los Seguimientos involucrados y se conserva la proporción de las demás obras. El período se sigue contando desde la primera OC histórica, incluso cuando ya no existe una OC en estado `cargada`. Los Seguimientos eliminados quedan excluidos.
- Se retiraron el icono, el modal, los eventos JavaScript y las operaciones de asignación manual. Las tres acciones AJAX anteriores responden HTTP 410. Se conservan los permisos, los helpers de conexión, consultas y resolución de OC, la auditoría de obra y el indicador de la obra vinculada. El saldo y el excedente monetarios se valorizan con el promedio ponderado histórico del jornal presupuestado. Se conservan el presupuesto vigente, la precisión del cálculo y las reglas de Materiales de la v1.7.
- `seguimiento_agentes` y sus relaciones históricas se conservan para una eventual reversión del código a v1.7 y continúan protegidas frente a escrituras genéricas. El cálculo v1.8 prescinde de esa tabla. Las migraciones A, B y C conservan su contenido. La v1.8 utiliza la vinculación y la fecha opcional creadas por B y C, sin migraciones adicionales.
- El cálculo agrupa las lecturas sin consultas por agente. En la comparación de DESA pasó de 11 a 9 `SELECT`. La mediana pasó de 28,8 a 56,0 ms y el percentil 95 de 126,4 a 234,9 ms. El incremento fue aceptado para DESA. MySQL recorre `obras_asistencia` para identificar a los agentes y recuperar sus fichajes con los índices existentes. Queda pendiente comprobar el rendimiento en producción.
- La validación incluyó 37 comprobaciones del modelo, 16 del controlador, 8 de JavaScript, una regresión de Materiales sobre 490 Seguimientos, la reconstrucción independiente de los resultados y la verificación de integridad de nueve tablas. El usuario aprobó en navegador el listado, el Panel y el recálculo al editar la fecha. H4 se verificó mediante pruebas aisladas y D7 mediante fixtures, sin un escenario de conflicto persistido en DESA.

### Panel de analítica v1.9

- **Estado actual**, **Materiales solicitados** y **Duración del circuito** se completan con datos del Seguimiento a través del endpoint existente. El Panel elimina las etiquetas DATO REAL y DATO DEMO.
- El estado prioriza la obra vinculada. Con una primera OC histórica y el cierre sin informar muestra **En ejecución**, independientemente de AEO. Una fecha efectiva válida determina **Obra finalizada**. El estado administrativo de OC y el comercial pueden coexistir con el operativo y se resuelven según el presupuesto vigente y el modo comercial activo.
- **Materiales solicitados** promedia el cumplimiento por línea `id_material + tarea_nro`. Cada línea aporta `MIN(cantidad solicitada confirmada / cantidad presupuestada, 1)` y el promedio se multiplica por 100. Se consideran cantidades presupuestadas positivas de tareas incluidas en el total vigente. Los adicionales, las cantidades sin confirmar, las solicitudes pendientes o rechazadas y los pedidos de otros presupuestos quedan fuera. Cada línea conserva su unidad y los excedentes no compensan faltantes. **0 %** indica ausencia comprobada de solicitudes confirmadas con base elegible, pedidos habilitados e historial suficiente. **N/A** indica que el KPI no aplica o los pedidos aún no están habilitados. **N/D** indica que falta evidencia suficiente. El detalle de Materiales conserva sus reglas.
- **Duración del circuito** usa hitos verificables y días calendario transcurridos. Una etapa del mismo día puede durar cero días y las etapas abiertas se calculan hasta hoy. Se distinguen la primera emisión, el ciclo comercial activo, la primera carga de OC del presupuesto y la primera OC histórica del Seguimiento. La ejecución termina en la fecha efectiva informada, cuando existe. Las fechas de agenda y de regularización histórica quedan fuera de la duración efectiva de Visita.
- **Presupuesto** conserva la primera emisión formal válida para el fin y el cálculo de días. Si un documento, el estado interno, el estado comercial aplicable o una OC vinculada acreditan el cierre sin fecha verificable de emisión, la etapa figura **Finalizada** con fin y días **N/D**. Un borrador sin evidencia de cierre figura **En curso**. Sin cabecera queda **Pendiente** y con evidencia insuficiente queda **N/D**. La fecha de aprobación, la fecha de la OC, `updated_at` y las regularizaciones históricas no se usan como fechas de emisión.
- El Panel conserva el cálculo de **Días transcurridos** desde el alta hasta hoy, el período inclusivo y la valorización de Jornales, las notas, pendientes, tablas de detalle, totales y desglose por agente. La integración agrupa las lecturas y no requiere migraciones nuevas.
- **Jornales** usa nueve indicadores con Arial Black local en peso 900, respaldo Arial e iconos Font Awesome. En escritorio se agrupan en cinco cantidades y cuatro indicadores de importes y estado. En pantallas más angostas, las filas se redistribuyen. La alineación centrada y la separación de 8 px redujeron la altura medida a 1.440 px de 182,44 a 118,75 px (34,9 %).
- La paleta usa `#405F73` para Presupuestado, `#0075CD` para Utilizado, `#193B59` para Importe presupuestado y `#288329` para saldos positivos. `#6C757D` identifica saldos o excedentes cero, consumo y estado dentro del presupuesto, N/D y N/A. `#C82333` distingue excedente, consumo y estado excedidos, y `#B51B25` el excedente monetario positivo. Se respetan las señales de cantidades inferiores a `0,0001`. Los importes redondeados a centavos no distinguen un positivo inferior a esa precisión de un cero recibido.
- **Validación aprobada.** La integración pasó 67 comprobaciones focalizadas y una regresión contra v1.8 sobre 490 Seguimientos. El diseño y la compactación pasaron 93 y 198 comprobaciones de navegador y renderizado, respectivamente. La corrección de Presupuesto pasó 25 fixtures PHP y cinco comprobaciones del renderizador. En su regresión, 487 respuestas quedaron idénticas y tres cambiaron únicamente en Presupuesto, con el mismo número de consultas. El usuario validó el Panel y la corrección en DESA autenticado.
- **Limitaciones vigentes.** Algunas fechas históricas son irrecuperables. Siguen pendientes las comprobaciones del rendimiento y del identificador del taller en producción. D7 conserva la cobertura con fixtures y H4 la validación con pruebas aisladas documentadas en v1.8.
- **Deuda preventiva de Orden de compra.** Si una OC activa carece de fecha de carga válida y la aprobación está fechada, la etapa puede aparecer **En curso** pese a existir evidencia de cierre. La revisión en DESA encontró cero casos. Producción quedó fuera de la revisión. Una corrección futura puede separar el estado acreditado de la disponibilidad de la fecha de carga.

### Panel de analítica v2.0

**Estado.** Cerrada y publicada en la rama `dashboard-analityc`. Está pendiente de integrar en `dev` y no se desplegó en producción. La migración D se ejecutó y validó en DESA. No debe asumirse que se ejecutó en otro entorno. La v2.0 identifica exclusivamente al Panel de analítica y no modifica la versión general de ADMINTECH.

#### Arquitectura funcional

- **Modelo híbrido.** Combina la asignación manual de agentes de la v1.7, la identificación automática de la v1.8 y los indicadores de la v1.9. No hay un selector de modo: un Seguimiento está en **modo manual** si tiene al menos una asignación vigente y en **modo automático** si no tiene ninguna. El Panel muestra el modo junto a la línea del período y el icono del listado lo indica con color y tooltip.
- **Modo automático.** Identifica a los agentes con fichajes de AEO no eliminados en la obra y el período, como en la v1.8. Los agentes nuevos se incorporan solos al aparecer su evidencia. El cálculo no filtra por perfil ni por estado actual del usuario.
- **Modo manual.** Se consideran exclusivamente los agentes asignados, con las mismas reglas de fichajes, novedades, multiplicadores, deduplicación y reparto entre obras. Cada jornada exige un fichaje del agente en la obra. La asignación sola no genera consumo y el modo se conserva aunque los asignados no tengan fichajes o novedades computables.
- **Titularidad por agente, fecha y obra.** Cuando varios Seguimientos elegibles comparten una obra física, cada jornada la recibe un único Seguimiento. (1) Un Seguimiento con el agente asignado manualmente tiene prioridad sobre los automáticos. (2) Si no hay titular manual, gana el automático con menor `previsitas.log_alta` y, a igualdad, el menor `id_previsita`. No se usa la fecha de vinculación de la obra. La resolución se hace por jornada y solo dentro de los períodos coincidentes: un Seguimiento automático más antiguo con período abierto conserva su prioridad sobre los posteriores mientras sus fechas coincidan, y el Panel del postergado informa cuántas jornadas se imputaron a otro Seguimiento. Los períodos no se modifican automáticamente. Una función pura (`seguimientoJornalesResolverTitular`) decide el titular y no depende del orden de apertura de los Paneles ni del orden de los resultados SQL.
- **Pendientes y jornadas sin titular.** La titularidad se resuelve antes de imputar o clasificar una jornada. Los pendientes ordinarios quedan solo en el Seguimiento titular. Si todos los Seguimientos elegibles de la obra están en modo manual y ninguno tiene al agente, sus jornadas **no se imputan**, no se cuentan como pendientes ni entran en utilizados o excedentes: el Panel informa las jornadas sin titular. Esa cantidad puede repetirse en los Paneles de otros Seguimientos de la misma obra y no es acumulable. No se duplican jornales ni valorizaciones, y se conserva el reparto proporcional entre obras.
- **Elegibilidad.** Se conservan los criterios de la v1.9: obra vinculada, OC histórica válida, período aplicable y Seguimiento no eliminado. No se agregaron exclusiones por estados Cancelada o Vencida. La fecha de finalización relevante es la del Seguimiento, no `obras.obra_estado`.
- **Cambio de modo y retroactividad.** Agregar la primera asignación cambia el Seguimiento a modo manual y quitar la última lo devuelve al automático. En ambos casos se recalcula todo el período, no solo desde la fecha de la operación, y el modal pide confirmación. No existe vigencia temporal por agente. Un Seguimiento antiguo que se vincule a una obra, o cuya fecha de finalización se modifique, también puede quedarse con jornadas que otro Seguimiento mostraba antes.
- **Red de seguridad D7.** El bloqueo D7 general se reemplazó por la resolución de titularidad. D7 sobrevive como protección excepcional: si dos Seguimientos tienen asignado al mismo agente con períodos superpuestos por datos preexistentes, o la antigüedad de dos automáticos no es comparable (`log_alta` nulo o inválido, sin inventar otro criterio), la jornada no se contabiliza en ninguno, se informa el conflicto (motivo `conflicto_entre_seguimientos`) y se identifican los Seguimientos involucrados.
- **H4.** Una OC histórica conserva el cálculo y la prioridad. Sin OC `cargada` no se pueden asignar agentes, pero sí quitarlos. Los perfiles autorizados conservan las operaciones de obra y fecha permitidas. Sin obra vinculada no se asignan agentes ni se imputan jornales; las asignaciones vigentes conservadas no se borran ni se desactivan y se revalidan al vincular una obra.

#### Persistencia

- **Tabla `seguimiento_agentes`.** Se reutiliza la tabla de relaciones agente-Seguimiento y se agrega la columna `vigente`. Las nueve relaciones históricas anteriores a la v1.8 se conservan y quedan inactivas (`vigente = 0`): ninguna se activa automáticamente.
- **Altas, bajas y reactivación.** Las altas insertan con `vigente = 1`. Reasignar un agente con una relación inactiva la reactiva y conserva `id_usuario_alta` y `created_at` originales; la restricción única `(id_previsita, id_usuario)` impide duplicados. La baja es lógica: pone `vigente = 0` y no borra filas.
- **Auditoría.** Las altas, reactivaciones y bajas se auditan en `SEGUIMIENTO - AGENTES` con el usuario responsable de la sesión. Las operaciones que no cambian el estado o que se rechazan no generan eventos de éxito.
- **Permisos.** La administración de agentes sigue limitada a `Super Administrador` y `Administrador`. Siguen sin poder asignarse `Super Administrador`, `Administrador` y `Administrativo`, ni usuarios inactivos o eliminados. La restricción no altera el cálculo automático, que no distingue perfiles.

#### Integridad y concurrencia

- **Prevención de duplicaciones (R8).** Un mismo agente no puede quedar asignado a dos Seguimientos de la misma obra con períodos superpuestos (un período sin fecha de finalización es abierto). Se permite en obras diferentes o con períodos disjuntos. Se valida al asignar un agente, al vincular una obra (se revalidan las asignaciones conservadas) y al modificar la fecha de finalización.
- **Bloqueos por obra.** Las validaciones y las escrituras se serializan con `GET_LOCK('admintech_seg_obra_<id_obra>')`, tomado por cada solicitud sobre su propia conexión, con relectura de los datos dentro del bloqueo. Se libera ante éxito, error, excepción o fin de la conexión, y si no se obtiene en 10 segundos la operación responde HTTP 503 sin escribir. Las operaciones sobre obras distintas no se bloquean entre sí. No se usan transacciones como garantía de atomicidad porque las tablas InnoDB y MyISAM conviven.
- **Protección de rutas genéricas.** Las rutas genéricas de escritura de `funciones.php` están bloqueadas para `materiales_visita`, `seguimiento_agentes`, `seguimiento_obras` y `ordenes_compra`. Las órdenes de compra se gestionan solo mediante su modelo específico: crear, editar o cambiar el estado de una OC no modifica `created_at`, de modo que la primera OC histórica sigue definiendo el inicio del período y una OC anulada lo conserva.
- **Eliminación y restitución de Seguimientos.** Un Seguimiento eliminado no compite y conserva sus asignaciones, que no se pueden consultar ni dar de baja mientras siga eliminado. La restitución no tiene un camino en la interfaz; si se realizara de forma excepcional sobre los datos y generara una doble asignación, D7 la contiene.

#### Migración

- **Archivo.** [`2026-12-17-A_seguimiento_agentes_vigente.sql`](11-migraciones_sql/2026-12-17-A_seguimiento_agentes_vigente.sql). Es la cuarta migración funcional del desarrollo del Panel (denominada D, tras A de agentes, B de obras y C de fecha de finalización) y usa el sufijo A porque es la primera migración de su día, conforme a la convención diaria.
- **Alcance.** Agrega únicamente la columna `seguimiento_agentes.vigente TINYINT(1) NOT NULL DEFAULT 0`. No modifica otras tablas, no activa asignaciones históricas y es aditiva e idempotente en MySQL 5.7.
- **Compatibilidad previa a la migración.** Sin la columna, el cálculo funciona en modo automático, el Panel informa que la asignación manual requiere la migración y las altas y bajas responden HTTP 503 sin escribir. La ausencia de la estructura se distingue de un error SQL real, que se informa como error y nunca se oculta como modo automático. La disponibilidad de la estructura debe verificarse de forma independiente en cada entorno.
- **Estado.** Se ejecutó y validó en DESA (registrada en el módulo de migraciones, con las nueve relaciones históricas inactivas). No debe asumirse que se ejecutó en producción.
- **Reversión a v1.7.** El código de la v1.7 desconoce `vigente`: si se volviera a él, leería también las relaciones inactivas como asignaciones. Una reversión debería acompañarse de una revisión de esas filas.

#### Interfaz

- **Icono y modal.** Se recuperó el icono `fa-people-roof` (gris `#6C757D` en modo automático y verde `#288329` en manual, con tooltip) y el modal de la v1.7, adaptado con indicador de modo, texto de ayuda, obra y mensajes de restricción. La primera alta y la última baja piden confirmación. El modal conserva su comportamiento estático.
- **Foco del buscador.** El buscador del selector de agentes recibe el foco al desplegarse, mediante los eventos `select2:open` y `shown.bs.modal`, solo en este modal.
- **Panel.** Mantiene sus nueve indicadores de Jornales, sin cambios de tamaño, colores ni tipografía, y agrega avisos discretos de modo, jornadas imputadas a otro Seguimiento, jornadas sin titular y migración pendiente. No se agrega un indicador permanente de pendientes cuando su cantidad es cero.
- **Responsive.** Validado en viewports de 1.440, 900 y 390 px. El listado conserva el comportamiento responsive existente (acciones accesibles al expandir la fila) y el Panel conserva la distribución de la v1.9: cinco y cuatro indicadores en escritorio y redistribución en anchos menores.

#### Validaciones

- **Regresión en DESA (datos reales, solo lectura).** Sobre 588 Seguimientos, 490 con datos y 98 nulos, los campos preexistentes del Panel resultaron idénticos a los de la v1.9, con y sin la migración; solo cambió el metadato que indica que la asignación manual está disponible. Esa equivalencia vale mientras no existan Seguimientos que compartan obra con asignaciones o prioridades distintas: en esos escenarios las nuevas reglas producen diferencias intencionales.
- **Pruebas funcionales con datos persistidos.** En una base MySQL aislada, con la estructura real, se ejecutaron los modelos y controladores reales: modo automático, manual, cambio de modo, reactivación, baja, prioridad manual, prioridad por antigüedad, desempate, superposiciones parciales, jornadas sin titular, pendientes, D7, reparto entre obras, H4, estados del Seguimiento, permisos y auditoría, además de las operaciones de obra y fecha. En escenarios de un único Seguimiento por obra, el cálculo coincide con el de la v1.9.
- **Concurrencia real.** Procesos PHP independientes con conexiones MySQL distintas y `GET_LOCK` real: altas y reactivaciones simultáneas incompatibles, alta contra cambio de fecha, alta contra vinculación o cambio de obra, operaciones independientes y liberación de bloqueos. Hubo 134 repeticiones persistidas. Los controles negativos, con el bloqueo anulado, reprodujeron la doble asignación y demostraron la sensibilidad de las pruebas.
- **Interfaz.** Validación visual autenticada en escritorio y validación en Chrome automatizado del listado, el modal y el Panel, incluidos el selector de agentes (14 comprobaciones) y el responsive en tres anchos (39 comprobaciones). Las pruebas de navegador usan servidores de dobles o fixtures, sin escribir en la base de DESA.
- **Integridad.** Las fuentes de datos relevantes no cambiaron durante las pruebas y las nueve relaciones históricas siguieron inactivas. El Seguimiento con consumo excedido de referencia en DESA conservó sus resultados.
- **Rendimiento.** La consulta de «otros Seguimientos» se reemplazó por una consulta agrupada de participantes con sus asignaciones vigentes y se agregó una comprobación de estructura. En DESA, con la migración ejecutada, 586 de 588 respuestas mantuvieron la cantidad de consultas; el Seguimiento de referencia pasó de 31 a 32 y otro de 28 a 30. La mediana fue de unos 6 ms y el percentil 95 de unos 24 ms. No se agregaron índices.

#### Limitaciones y pendientes

- Siguen pendientes las comprobaciones del rendimiento y del identificador del taller en producción.
- Algunas fechas históricas son irrecuperables.
- Los importes redondeados a centavos no distinguen un positivo inferior a esa precisión de un cero recibido.
- Deuda preventiva de OC: si una OC activa carece de fecha de carga válida y la aprobación está fechada, la etapa puede aparecer **En curso** pese a existir evidencia de cierre. La revisión en DESA encontró cero casos y producción quedó fuera de la revisión.
- La restitución excepcional de un Seguimiento eliminado con asignaciones queda cubierta por D7.
- Mejoras generales de accesibilidad pendientes (la validación incluyó teclado en el selector de agentes, pero no lectores de pantalla ni otros navegadores).
- El foco automático del buscador queda pendiente en otros Select2 del sistema, como el del modal de obra.
- **ADMINTECH — Normalización integral de codificación UTF-8.** Requerimiento independiente pendiente: se detectaron datos almacenados con codificación incorrecta y conexiones PHP con distintos juegos de caracteres.
- **ADMINTECH — Seguridad integral.** Requerimiento independiente y prioritario por la deuda técnica identificada. La protección de `ordenes_compra` frente a escrituras genéricas no lo reemplaza.

### Panel de analítica v2.1

**Estado.** Cerrada y publicada en la rama `dashboard-analityc`. Está pendiente de integrar en `dev` y no se desplegó en producción. No requiere migraciones nuevas. La v2.1 identifica exclusivamente al Panel de analítica y no modifica la versión general de ADMINTECH.

#### Objetivo funcional

- El Panel de analítica se abre ahora para todos los perfiles que ya tienen acceso al módulo **Seguimiento de obra**, con el mismo criterio que el listado. No amplía el acceso al módulo.
- La información monetaria del Panel queda reservada a `Super Administrador` y `Administrador`. Los demás perfiles con acceso ven únicamente la información operativa.
- Consultar el Panel no otorga permisos de escritura, asignación de agentes, vinculación de obras, edición de fechas, autorización de materiales ni modificación de órdenes de compra.

#### Matriz de permisos

- **Super Administrador y Administrador:** acceso al Panel con información operativa y monetaria, para todos los Seguimientos del listado.
- **Técnico y Técnico Administrativo:** acceso al Panel con información exclusivamente operativa, para todos los Seguimientos del listado. Se acepta también la escritura `Tecnico` sin acento.
- **Administrativo:** acceso al Panel con información exclusivamente operativa, limitado a los Seguimientos de su bandeja existente (ver la sección siguiente).
- **Operario, perfil desconocido o vacío y solicitud sin sesión:** sin acceso al Panel. Se aplica denegación segura.
- La autorización monetaria es un permiso independiente (`perfilPuedeVerImportesPanelAnaliticaSeguimiento`): no reutiliza los de administrar agentes ni autorizar materiales, aunque hoy coincidan los perfiles. El acceso general al Panel se resuelve con el mismo helper que el icono del listado, de modo que ambos no pueden diferir.

#### Restricción del Administrativo

- Puede consultar el Panel de un Seguimiento solo si ese Seguimiento figura en su bandeja: previsitas Programadas, Reprogramadas o Vencidas, y previsitas Ejecutadas cuya orden de compra está habilitada. Los filtros de tiempo, búsqueda y estado del listado no son reglas de autorización.
- El servidor lo verifica individualmente en cada consulta (`perfilPuedeConsultarSeguimientoEnPanelAnaliticaEnConexion`). La regla pura es `seguimientoEstaEnBandejaAdministrativa`. Un Seguimiento fuera de la bandeja, inexistente o eliminado se responde como no encontrado (HTTP 404), sin revelar su existencia. Cualquier error al evaluar la elegibilidad deniega el acceso.
- La elegibilidad reproduce la lógica del listado (último presupuesto, estado comercial activo según el modo del circuito y orden de compra activa más reciente). Debe mantenerse consistente con el listado si este cambia.

#### Seguridad del Panel

- **Perfil efectivo verificado en el servidor.** En cada consulta se relee al usuario de la sesión desde la base de datos. Un usuario inexistente, no activo o eliminado no tiene acceso (HTTP 401). Si el permiso no puede verificarse, se deniega (HTTP 403). El perfil guardado en la sesión no es la fuente de la decisión y nunca se toma un perfil, un indicador de visibilidad ni un identificador de usuario enviados por el navegador.
- **Simulador del Super Administrador.** Se respeta el simulador legítimo de perfiles: el perfil simulado rige solo si el perfil real en la base es `Super Administrador` y el simulado es uno de los perfiles simulables. Una sesión de otro perfil con datos de simulación manipulados conserva su perfil real.
- **Proyección por lista blanca.** Para los perfiles sin importes, la respuesta se arma con `proyectarDashboardSeguimientoOperativo`, que copia solo los campos enumerados de forma explícita. Se aplica después de calcular la respuesta completa, no altera ninguna regla de cálculo y no modifica la entrada. Un campo nuevo que se agregue a la respuesta completa no llega a esos perfiles hasta que se incorpore a la lista de forma deliberada.
- **Campos excluidos, ausentes y no sustituidos.** Para los perfiles sin importes se omiten el monto presupuestado y su moneda, el importe presupuestado, el saldo y el excedente monetarios de Materiales, el importe de cada línea de Jornales, los importes totales, saldo y excedente monetarios de Jornales y el valor promedio del jornal. Esos campos no se reemplazan por cero, `null`, N/D ni asteriscos: no existen en la respuesta. Las cantidades, saldos y excedentes en cantidades, porcentajes, estado de consumo, desglose por agente, pendientes, titularidad, modo, duración del circuito y el porcentaje de Materiales solicitados se conservan.
- **Contrato de la respuesta.** `{ ok, visibilidad_monetaria, data }`. Solo el valor booleano `true` habilita la presentación monetaria en la interfaz. Para `Super Administrador` y `Administrador`, `data` es idéntico al de la v2.0 con los mismos datos de entrada.
- **Sin almacenamiento.** Todas las respuestas del Panel, de éxito o de error, llevan `Cache-Control: no-store, private` y `Pragma: no-cache`.
- **Solicitudes obsoletas y errores.** Se conserva el tratamiento de solicitudes obsoletas y el reinicio del modal en cada apertura. Una respuesta lenta de otro Seguimiento no sobrescribe el Panel abierto y un error no deja información monetaria anterior visible. Si el servidor informa que se perdió el permiso, el modal pasa a la versión operativa y no vuelve a mostrar importes hasta recargar la página. El navegador no guarda respuestas del Panel en `localStorage`, `sessionStorage` ni cookies.

#### Interfaz

- **Con importes (`Super Administrador` y `Administrador`).** Cuatro tarjetas superiores, nueve indicadores de Jornales (cinco y cuatro en escritorio), diez columnas en Materiales, cinco columnas en el detalle de Jornales, importes y totales completos, y la nota del valor promedio del jornal. Es el diseño de la v2.0 sin cambios.
- **Operativa (demás perfiles autorizados).** Tres tarjetas superiores de ancho uniforme, sin la tarjeta Monto presupuestado. Seis indicadores de Jornales: Presupuestado, Utilizado, Saldo, Excedido, Consumo y Estado. Siete columnas en Materiales y cuatro en el detalle de Jornales. Sin importes, totales monetarios, nota de valorización, encabezados monetarios, tarjetas vacías ni mensajes de acceso restringido. El marcado se genera en el servidor según el permiso, de modo que el HTML de estos perfiles no incluye elementos monetarios, y los marcadores de carga, vacío y error ajustan su `colspan` a las columnas reales de cada tabla.
- **Responsive.** En la versión operativa, a 1.440 px los seis indicadores ocupan una fila, a 900 px se distribuyen tres más tres y a 390 px dos más dos más dos. La versión con importes conserva la distribución de la v2.0 en los tres anchos. Se mantienen colores, tipografías y reglas semánticas de las v1.9 y v2.0.

#### Versionado del JavaScript

- El listado (`01-views/seguimiento_de_obra_listado.php`) carga `presupuestosAcciones.js` con el parámetro `?v=` calculado con `filemtime` sobre el propio archivo, el mismo patrón que ya se usa para `custom.css` en el formulario de Seguimiento. Evita que un navegador reutilice el JavaScript de una versión anterior frente a un servidor que ya responde con el contrato nuevo.
- El valor depende de la fecha de modificación del archivo: un despliegue que conserve una fecha de modificación antigua no cambiaría el parámetro. No se modificó la política general de caché de ADMINTECH ni la ubicación de la etiqueta.

#### Compatibilidad

- No requiere migraciones nuevas y conserva todas las anteriores, incluida la migración D de la v2.0.
- Conserva el modelo híbrido de la v2.0 (modos manual y automático, titularidad, D7 y H4), el cálculo de Jornales, la valorización, la fecha de finalización y las reglas de imputación. La proyección operativa se aplica después del cálculo.
- No modifica los permisos de escritura ni los de otros módulos. Los Técnicos conservan sin cambios su acceso a Presupuestos, Materiales y demás módulos.

#### Evidencia de validación

Se distinguen las pruebas según su procedencia.

- **Pruebas puras, dobles y fixtures (sin MySQL real).** 38 comprobaciones PHP puras de los helpers, el perfil efectivo, la regla de bandeja y la proyección. 20 comprobaciones HTTP del controlador real con dobles solo para el acceso a la base de datos. 37 comprobaciones visuales en Chrome con fixtures. En total, 95. Se ejecutaron antes de contar con el entorno de DESA.
- **MySQL real (DESA, solo lectura).** El código real del perfil efectivo se ejecutó con usuarios activos, desactivados, eliminados e inexistentes, perfil vacío, simulador y disfraz manipulado. El SQL de la bandeja del Administrativo coincidió en 588 de 588 Seguimientos con la lógica del listado. Los caminos que DESA no tenía (Programada, Reprogramada, orden de compra pendiente, observada o anulada, historial comercial de cada modo y varios presupuestos) se verificaron con tablas temporales de sesión, que no persisten datos.
- **Regresión contra v2.0 (MySQL real).** Sobre 588 Seguimientos, 490 con datos y 98 nulos (los eliminados), `data` resultó idéntico al de la v2.0 en las 490 respuestas, y la proyección operativa equivale a la respuesta de la v2.0 sin las rutas monetarias. Las 151 rutas de claves de la respuesta son las mismas en ambas versiones.
- **Chrome real con datos reales del modelo.** 48 comprobaciones con el modal renderizado por PHP 8.1.34, el JavaScript real y respuestas reales del modelo (transporte simulado, sin sesión autenticada): versión con importes idéntica a la de la v2.0, versión operativa sin ningún texto ni atributo monetario, estados de carga, vacío y error, respuestas obsoletas, pérdida de permiso y los anchos de 1.440, 900 y 390 px.
- **Apache real.** Respuesta 401 con las cabeceras de no almacenamiento ante solicitudes sin sesión, incluidos intentos de ampliar permisos mediante parámetros POST y GET y una cookie de sesión inventada. El JavaScript versionado se sirve con el mismo contenido que la URL sin versión.
- **Navegador real y caché.** En un Chrome aislado, la URL sin versión se reutilizó desde la caché sin consultar al servidor; la URL con `?v=` distinto se descargó de nuevo; con la misma URL versionada se reutilizó la caché; y un parámetro nuevo provocó otra descarga.
- **Sesión autenticada supervisada.** El responsable validó el Panel con una sesión real, recorriendo los seis perfiles mediante el simulador del Super Administrador (no con seis cuentas independientes): 72 consultas HTTP autenticadas sin fugas monetarias, denegación del Operario, restricción efectiva del Administrativo, cabeceras correctas en las respuestas 200, 403, 404 y 422, prueba controlada de parámetros enviados por el cliente y carga del JavaScript versionado. El perfil original se restauró al finalizar.

#### Limitaciones y pendientes

- La confidencialidad implementada corresponde al Panel de analítica y a su canal de consulta. No es una restricción de toda la aplicación: otros módulos y mecanismos de lectura genéricos no se modificaron.
- **ADMINTECH — Seguridad integral.** Requerimiento independiente y prioritario. La restricción del Panel no lo reemplaza.
- **ADMINTECH — Normalización integral de codificación UTF-8.** Requerimiento independiente pendiente.
- La elegibilidad del Administrativo reproduce la lógica del listado y debe mantenerse consistente con él.
- Los anchos de 900 y 390 px se validaron en pruebas de navegador aisladas, no en la sesión autenticada final.
- La respuesta HTTP 500 se validó con pruebas aisladas: no se provocaron errores deliberados en DESA.
- Si se pierde el permiso con la página abierta, el modal solo degrada a la versión operativa; volver a ver importes requiere recargar la página.
- El versionado por `filemtime` depende de la fecha de modificación del archivo. El formulario de Seguimiento también carga `presupuestosAcciones.js`, sin versión, y el listado conserva la etiqueta del script después del cierre del documento.
- Un usuario activo con perfil vacío recibe HTTP 401 en lugar de 403. Las previsitas con estado de visita nulo no aparecen en el listado, pero los perfiles con acceso completo pueden consultarlas en el Panel por acceso directo (comportamiento heredado de la v2.0).
- Las limitaciones de la v2.0 siguen vigentes.

### Pedido de Materiales - Reglas de botones e iconos

- **BRP - Realizar pedido**
- **BRP-001:** El boton permanece visible siempre. Mientras todas las cantidades de la columna Pedido sean `0`, se muestra gris y deshabilitado. Cuando al menos una cantidad de Pedido sea mayor que `0`, se habilita y se muestra verde. Aplica a Materiales presupuestados y Materiales agregados.
- **BRP-002:** Cuando el BRP esta habilitado y el usuario hace clic, se muestra un SweetAlert normal de confirmacion con icono success. El modal incluye una tabla con las columnas **Descripcion** y **Cantidad**, listando solo materiales con cantidad de Pedido mayor que `0`. La descripcion se muestra solo hasta el primer caracter `|`. El modal incluye botones **Confirmar** y **Cancelar**. Confirmar inicia el guardado previo del snapshot y la confirmacion backend formal definida en **PM-PED-006**; el ciclo visual solo avanza si el backend responde correctamente.
- **BRP-002-B:** El titulo del SweetAlert del BRP mantiene el mismo tamaño visual que el titulo del SweetAlert de autorizacion, para conservar consistencia visual entre modales.
- **BRP-003:** Si el pedido llega a una instancia de autorizacion, ya sea por un material presupuestado o por un material agregado, el BRP vuelve a estado gris y deshabilitado hasta que la autorizacion quede aprobada. Esta regla tiene prioridad sobre BRP-001: aunque existan cantidades de Pedido mayores a `0`, el BRP no se habilita mientras haya autorizacion pendiente.
- **BRP-004 / PM-PED-001:** Al confirmar un pedido, su columna queda congelada e inmutable y, mientras no sea el Pedido #5, se crea la siguiente columna en `0`. **Inicial** no se reinicia y **Solicitado** continua siendo la suma acumulada de todas las columnas Pedido. BRP, el SweetAlert y las reglas de autorizacion trabajan exclusivamente con el pedido activo. Al iniciar cada nuevo ciclo se restablece la autorizacion visual a `Sin solicitud`, se limpian datos temporales del ciclo anterior y se habilitan nuevamente las acciones de cantidad. El avance visual ocurre despues de la confirmacion backend formal y se conserva mediante el snapshot posterior.
- **PM-AUT-001:** En Materiales presupuestados, cuando una fila entra en autorizacion pendiente, la columna **Pedido** muestra la suma de la cantidad presupuestada/inicial mas la cantidad adicional solicitada a autorizar. Mientras la autorizacion este pendiente, los botones/iconos `+` y `-` de esa fila quedan deshabilitados y no ejecutan acciones hasta que la autorizacion sea aprobada o rechazada. Esta regla convive con **BRP-003**, por lo que el BRP permanece deshabilitado mientras exista autorizacion pendiente.
- **PM-AUT-002:** En Materiales agregados, cuando una fila esta en autorizacion pendiente, se bloquean las acciones de modificacion de cantidad y sus handlers no ejecutan acciones. A diferencia de Materiales presupuestados, el icono/boton de eliminar permanece habilitado y operativo. Esta regla convive con **BRP-003**, por lo que el BRP permanece deshabilitado mientras exista autorizacion pendiente.
- **PM-AUT-003:** Toda fila pendiente mantiene su estado en la columna **Autorizacion**. Los controles **Autorizar** y **Rechazar** se muestran en **Acciones** solo a `Super Administrador` y `Administrador`; `Tecnico`, `Técnico` y `Tecnico Administrativo` pueden generar y guardar solicitudes pendientes, pero no decidirlas. La decision se procesa exclusivamente en backend con el usuario y perfil de sesion; no existe accion de revertir.
- **PM-AUT-004:** Mientras una fila de material este en autorizacion pendiente, los iconos/botones de agregar y quitar cantidad (`+` y `-`) desaparecen de la columna **Acciones**. En ese estado se muestran **Autorizar** y **Rechazar**. Una vez que la fila queda **Autorizada** o **Rechazada**, **Autorizar/Rechazar** desaparecen y `+`/`-` permanecen ocultos hasta el inicio del siguiente pedido activo, cuando las acciones vuelven a estar disponibles. En Materiales agregados, el icono/boton eliminar permanece visible, habilitado y operativo. No existe accion de revertir.
- **PM-AUT-005:** Los tooltips de los iconos de acciones del Pedido de Materiales (`+`, `-`, eliminar, Autorizar y Rechazar) deben usar el patron de tooltip vigente del sistema y mostrarse arriba o abajo, no lateralmente. Los controles **Autorizar/Rechazar** deben quedar alineados visualmente como los demas iconos de accion, conservando color semantico: **Autorizar** en verde y **Rechazar** en rojo. Los tooltips de acciones deben conservar el patron visual del sistema, pero nunca deben bloquear el clic: los tooltips dinamicos se inicializan una sola vez, se ocultan al ejecutar una accion y se eliminan correctamente antes de reemplazar controles.
- **PM-AUT-006 / PM-PED-002:** Las reglas de autorizacion se aplican al pedido activo utilizando como limite el total acumulado de todas las columnas Pedido. En Materiales presupuestados, si la suma de pedidos confirmados mas el pedido activo supera la cantidad Inicial, el pedido activo requiere autorizacion. En Materiales agregados, cuyo Inicial de referencia es `0`, cualquier cantidad positiva del pedido activo requiere autorizacion. La autorizacion modifica unicamente el pedido activo y nunca altera pedidos historicos congelados.
- **PM-AUT-007:** La autorizacion de excedentes de Pedido de Materiales es una decision backend formal. Solo `Super Administrador` y `Administrador` pueden autorizar o rechazar; los perfiles tecnicos pueden solicitar, pero no decidir, y `Administrativo` no accede al modulo. `pedido_materiales_autorizaciones` registra la decision vigente por previsita, numero de pedido y clave estable de fila, junto con cantidades, hash de contexto, usuario autorizante, fecha y motivo opcional. El snapshot puede guardar solicitudes `pendiente`, pero no puede convertirlas en `autorizada` o `rechazada` sin una decision formal registrada, ni cambiar las cantidades cubiertas por esa decision. La confirmacion backend exige una autorizacion formal vigente para todo agregado positivo o excedente presupuestado.
- **PM-PED-003 / BRP-005:** El flujo de Pedido de Materiales permite hasta cinco columnas de pedido: **Pedido #1** a **Pedido #5**. Al confirmar un pedido del #1 al #4, la columna confirmada queda congelada e inmutable y se crea la siguiente columna en `0`, que pasa a ser el pedido activo y hereda todas las reglas de cantidades, autorizacion, BRP, SweetAlert, materiales agregados y tooltips. Al confirmar **Pedido #5**, no se crea Pedido #6, el flujo queda finalizado y el BRP permanece visible, gris y deshabilitado. Cada confirmacion pasa por un punto central preparado para incorporar acciones y eventos adicionales en una etapa posterior. La logica del ciclo sigue siendo frontend, pero el estado ya puede persistirse mediante snapshots del modulo.
- **PM-PED-004:** Los cards de la columna de pedido activa se diferencian mediante el color cian del sistema, mientras los pedidos historicos conservan el gris original. Los encabezados mantienen siempre su estilo estandar de fondo gris claro y texto oscuro. La columna activa se delimita ademas mediante un contorno gris claro, moderado y con esquinas redondeadas alrededor del encabezado y sus celdas en ambas tablas. Al cambiar de pedido, el contorno pasa a la nueva columna activa. Al finalizar Pedido #5, todas las columnas quedan grises y sin contorno activo.
- **PM-PED-005 / BRP-006:** El modulo permite guardar un snapshot del estado actual del Pedido de Materiales mediante el boton **Guardar pedido**, ubicado junto a **Realizar pedido**. El guardado persiste columnas visibles, cantidades por pedido, pedido activo, estado finalizado, materiales presupuestados/agregados y estados de autorizacion relevantes, registrando fecha, hora, usuario y tipo de accion (`guardar` o `realizar`). El boton solo se habilita si existen cambios pendientes. **Guardar pedido** no confirma pedidos ni avanza ciclos; solo conserva el estado para retomarlo. **Realizar pedido** guarda snapshot antes de continuar con la confirmacion del pedido activo y vuelve a guardar el nuevo estado luego del avance de ciclo para que el modulo pueda retomarse tal como quedo.
- **PM-PED-006:** Al ejecutar **Realizar pedido**, el pedido activo se confirma en backend como entidad propia antes de avanzar visualmente al siguiente ciclo. La confirmacion se guarda en `pedido_materiales_pedidos` y `pedido_materiales_pedido_detalles`, con cabecera unica por `id_previsita + numero_pedido`, referencia al presupuesto y la Orden de Compra habilitante, usuario de sesion, fecha backend y detalle congelado de las cantidades confirmadas. Esta confirmacion es idempotente: reintentar el mismo pedido con el mismo detalle no lo duplica; si el detalle difiere, se rechaza el avance por conflicto. PM-PED-006 no genera PDF ni envia correo durante la confirmacion; la generacion posterior del documento corresponde a PM-MAIL-002 y el envio posterior a PM-MAIL-003.
- Los avisos transitorios de exito y error del guardado y actualizacion de Pedido de Materiales usan el toast central del sistema definido en `07-funciones_js/funciones.js`, con cierre automatico. SweetAlert2 queda reservado para modales de confirmacion o decision, como la confirmacion de **Realizar pedido** y los flujos de autorizacion.
- El snapshot de Pedido de Materiales toma su contexto desde `window.SEGUIMIENTO_PEDIDO_MATERIALES`, incluyendo `id_previsita` y la URL de guardado, para evitar depender nominalmente de la configuracion JS de Orden de Compra.
- Las cantidades del snapshot se normalizan como valores numericos antes de volver al frontend para evitar interpretar decimales SQL como `1200000000.0000` bajo la misma logica usada para textos visuales con separadores de miles.
- Persistencia tecnica del snapshot de Pedido de Materiales:
  - SQL versionado: `11-migraciones_sql/2026-07-07-A_pedido_materiales_snapshots.sql`.
  - Tablas nuevas: `pedido_materiales_snapshots` (cabecera por `id_previsita`) y `pedido_materiales_snapshot_detalles` (detalle por fila/material).
  - Endpoint: `03-controller/pedidoMaterialesController.php`.
  - Modelo: `04-modelo/pedidoMaterialesSnapshotModel.php`.
  - Seguridad: el usuario del guardado se toma exclusivamente de `$_SESSION['usuario']['id_usuario']`; no se acepta desde POST/JSON.
  - Convivencia con legado: `materiales_visita` sigue registrando movimientos unitarios del flujo actual, mientras el snapshot persiste el estado completo reanudable del modulo.
- Persistencia tecnica de autorizaciones de Pedido de Materiales:
  - SQL versionado: `11-migraciones_sql/2026-07-31-A_pedido_materiales_autorizaciones_backend.sql`.
  - Tabla nueva: `pedido_materiales_autorizaciones`, independiente del detalle reemplazable del snapshot y unica por `id_previsita + numero_pedido + clave_fila`.
  - Endpoint: accion `resolver_autorizacion_pedido_materiales` de `03-controller/pedidoMaterialesController.php`.
  - Modelo: `04-modelo/pedidoMaterialesAutorizacionesModel.php`, que centraliza identidad de fila, contexto de cantidades, auditoria, proteccion del snapshot y validacion previa a la confirmacion.
  - Seguridad: `id_usuario_autorizacion` y el perfil se resuelven exclusivamente desde `$_SESSION`; el endpoint no acepta usuario ni perfil desde POST/JSON.
- Persistencia tecnica de pedidos confirmados:
  - SQL versionado: `11-migraciones_sql/2026-07-29-A_pedido_materiales_pedidos_confirmados.sql`.
  - Tablas nuevas: `pedido_materiales_pedidos` (cabecera unica por previsita y numero de pedido) y `pedido_materiales_pedido_detalles` (detalle inmutable con cantidades mayores que cero).
  - Endpoint: accion `confirmar_pedido` en `03-controller/pedidoMaterialesController.php`.
  - Modelo: `04-modelo/pedidoMaterialesPedidosModel.php`.
  - Habilitacion: una confirmacion nueva exige una Orden de Compra activa `cargada` u `observada` para el presupuesto mas reciente de la previsita.
  - Idempotencia: la clave unica se complementa con un hash canonico del detalle; un reintento identico recupera la confirmacion existente y uno divergente devuelve conflicto.
  - Reintento historico: un pedido ya confirmado con el mismo hash se recupera de forma idempotente aunque su Orden de Compra haya dejado de estar activa; la validacion de OC habilitante aplica exclusivamente al alta de una confirmacion nueva.
- Persistencia tecnica del PDF de pedidos confirmados:
  - SQL versionado: `11-migraciones_sql/2026-07-29-B_pedido_materiales_pedido_documentos.sql`.
  - Tabla nueva: `pedido_materiales_pedido_documentos`, con un documento vigente de tipo `pedido_materiales_pdf` por pedido confirmado, ruta controlada, MIME, tamano, hash y usuario de sesion que lo genero.
  - Fuente: `pedido_materiales_pedidos` y `pedido_materiales_pedido_detalles`; las cantidades no se reconstruyen desde snapshot, DOM, `materiales_visita` ni frontend.
  - Modelo: `04-modelo/pedidoMaterialesPdfModel.php`, que genera un PDF A4 multipagina desde backend sin depender del navegador y devuelve rutas/metadatos reutilizables por el futuro envio.
  - Datos visibles: el numero de presupuesto se obtiene del documento asociado a la aprobacion comercial vigente (`presupuesto_historial_comercial.id_documento_emitido` hacia `presupuesto_documentos_emitidos.nombre_archivo`) y se presenta con el mismo codigo del PDF aprobado, nunca con `id_presupuesto` como numero principal. Si ese documento confiable no esta disponible, se informa `No disponible`. El usuario del pedido se toma de `pedido_materiales_pedidos.id_usuario_confirmacion` y se completa con la tabla `usuarios`.
  - Identificacion y listado: los PDFs muestran el identificador visible como `ID`, no como `Previsita`; los archivos nuevos se nombran con `ID_{id}` e `INTERNO_{id_pedido}`. La pantalla lista por `numero_pedido` los PDFs existentes usando exclusivamente `pedido_materiales_pedidos` y `pedido_materiales_pedido_documentos`, y descarga por ID de pedido sin aceptar rutas del cliente.
  - Archivos: `uploads/pedido_materiales/{id_previsita}/pedidos/`, con nombre deterministico construido exclusivamente desde IDs numericos del pedido confirmado.
  - Endpoint: acciones `generar_pdf_pedido` y `descargar_pdf_pedido` de `03-controller/pedidoMaterialesController.php`; la descarga recibe solo el ID del pedido, resuelve la ruta registrada en DB y valida que permanezca dentro del directorio permitido.
- Persistencia tecnica del envio por correo:
  - SQL versionado: `11-migraciones_sql/2026-07-29-C_pedido_materiales_pedido_envios.sql`.
  - Tabla nueva: `pedido_materiales_pedido_envios`, con una fila vigente por pedido y tipo, estados `pendiente`, `procesando`, `enviado`, `simulado` o `error`, cantidad de intentos, destinatarios resueltos desde configuracion, documento adjunto, ultimo error saneado y usuario de sesion.
  - Modelo: `04-modelo/pedidoMaterialesEnviosModel.php`, que reclama cada intento en una transaccion corta, reutiliza o genera el PDF backend y registra el resultado sin mantener locks durante SMTP. En modo real valida la configuracion activa y envia por PHPMailer; en simulacion no carga el transporte SMTP.
  - Endpoint: accion `enviar_correo_pedido` de `03-controller/pedidoMaterialesController.php`; recibe exclusivamente el ID del pedido confirmado. No acepta destinatarios, asunto, cuerpo, credenciales ni rutas desde el cliente.
  - Idempotencia: un envio `enviado` responde como ya realizado sin repetir SMTP, un envio `simulado` responde `ya_simulado=true` sin incrementar intentos ni duplicar la fila, `procesando` bloquea un segundo intento concurrente y `error` permite reintentar manualmente.
  - Simulacion local: en un entorno no productivo (`APP_ENV=development`, `local`, `test`, `qa` o equivalente) puede inyectarse `ADMINTECH_PEDIDO_MATERIALES_MAIL_SIMULACION=1` en el ambiente del servidor PHP. El modo genera o reutiliza el PDF, registra `estado=simulado`, conserva `fecha_envio=NULL`, no usa SMTP ni PHPMailer y nunca se activa por datos enviados desde el cliente. La variable se ignora cuando el ambiente es productivo.
  - Plantilla: `asunto_base` y `cuerpo_base` admiten `{numero_pedido}`, `{id_previsita}`, `{id_presupuesto}`, `{id_orden_compra}` y `{fecha_confirmacion}`. El cuerpo se envia como texto plano y el PDF se resuelve exclusivamente desde backend.
  - Estado en pantalla: la seccion **PDFs generados** muestra tambien el estado persistido del envio por pedido. El boton manual se reserva para pedidos no enviados o con `error`; cuando el estado es `enviado` o `simulado`, la UI informa **Correo enviado** o **Correo simulado** y evita presentarlo como accion pendiente.
  - Manejo de error: una falla de configuracion, PDF o SMTP se sanea y queda en estado `error`; no revierte el pedido confirmado, el snapshot posterior ni el documento generado. La card del pedido ofrece **Reintentar correo** cuando corresponde.
  - Pendientes posteriores: prueba contra un SMTP real o sandbox autorizado, mejoras de plantilla, monitoreo y reintentos avanzados y CSRF.

- Cuando la OC queda lista para carga (`pendiente`) y el perfil puede editar (`Administrativo`, `Administrador` o `Super Administrador`), `collapse4_OC` debe mostrarse expandido inicialmente y tambien reabrirse al recalcular el estado desde backend; los perfiles tecnicos conservan solo lectura y no fuerzan apertura editable.
- Una OC `anulada` no cuenta como activa y no bloquea una nueva carga: si el presupuesto sigue `APROBADO` y no hay otra OC activa, el backend vuelve a calcular estado `pendiente` y el formulario queda disponible para perfiles con edicion. El bloqueo de edicion por pedido de materiales queda pendiente hasta que exista una regla formal del circuito; por ahora `materiales_visita` no bloquea la OC.
- Paso 5 de OC conecta el boton `OC` del historial comercial de presupuesto en `07-funciones_js/presupuestosAcciones.js` con el acordeon real: si la vista ya contiene `#collapse4_OC`, cierra el modal de historial, cierra otros acordeones, abre el acordeon OC y enfoca el bloque; si el usuario esta fuera del formulario, navega a `seguimiento_form.php?acci=e&id={id_previsita}&oc=1#collapse4_OC`. En `01-views/seguimiento_form.php`, el parametro `oc=1` tiene prioridad de apertura exclusiva para que no queden abiertos Pre-visita, Visita ni Presupuesto. Ya no muestra alerta de funcionalidad en desarrollo.
- Paso 6 de OC deja la columna `Orden de compra` como badge definitivo del listado: `No habilitada` sigue siendo calculado cuando el presupuesto no esta aprobado, `OC`/`Pendiente` se muestra en dos lineas para presupuestos aprobados sin OC activa, y cuando existe OC activa se usa el `numero_oc` real de `ordenes_compra` junto con el estado persistido `Cargada` u `Observada`. Las OC `anulada` no cuentan como activas y hacen que un presupuesto aprobado vuelva a verse como `OC Pendiente`; no se inventan numeros ni estados.
- Paso 7 de OC exige PDF respaldatorio para crear o conservar una OC activa: `guardar_orden_compra` bloquea altas sin archivo, `actualizar_orden_compra` permite editar sin reemplazar solo si la OC ya tiene PDF y exige archivo para registros legacy sin respaldo. Los PDF se validan por extension `.pdf`, firma real `%PDF`, MIME `application/pdf`, tamaño mayor a cero y maximo 5 MB; se guardan en `uploads/presupuestos/{id_presupuesto}/ordenes_compra/` y se sirven por `descargar_pdf_orden_compra` desde `03-controller/ordenesCompraController.php`. Los perfiles administrativos pueden cargar/reemplazar; `Tecnico` y `Tecnico Administrativo` solo consultan/descargan.
- El bloque `Documentacion OC` permite consultar el presupuesto aprobado vigente sin exponer rutas de `uploads`: resuelve el ultimo evento comercial `APROBADO` del modo activo, exige que su documento asociado tenga un envio exitoso en ese mismo modo y sirve el PDF inline desde `03-controller/presupuestos_guardar.php` con validacion de sesion, perfil, presupuesto, previsita, documento y ruta fisica. La accion de consulta esta disponible para `Administrativo`, `Administrador`, `Super Administrador`, `Tecnico` y `Tecnico Administrativo`, abre una pestaña nueva y no modifica la OC.
- La integracion OC -> Clientes se limita al alta automatica opcional de cliente nuevo al crear una OC: `guardar_orden_compra` verifica el CUIT normalizado contra `clientes`, no actualiza clientes existentes y, si no encuentra coincidencia, devuelve `requires_cliente_confirmation=true` para que la UI muestre un modal SweetAlert2 `warning` con las opciones `Si, dar de alta cliente` y `No, solo guardar OC`. Si el usuario confirma, se crea el cliente con los campos disponibles del circuito compatibles con el maestro `clientes` mediante consultas preparadas; si rechaza, la OC se guarda sin tocar Clientes. La deteccion es exclusivamente por CUIT y la creacion queda restringida a perfiles que ya pueden editar OC (`Administrativo`, `Administrador`, `Super Administrador`).
- Paso 9A/9B de OC agrega campos administrativos adicionales a `ordenes_compra` para nombre de fantasia y direccion fiscal del proveedor, direccion de obra alternativa, contactos de compras y obra/mantenimiento, URLs de portales de facturacion e ingreso a obra, caucion y poliza RC. Los portales guardan solo URLs, sin usuarios ni contrasenas; se mantienen fuera de alcance CTA CTE, FC, NC, pagos, retenciones, items e historial propio. Esos campos son opcionales para compatibilidad de despliegue: si la tabla base existe pero todavia no se aplico la migracion 9A, el circuito OC base no se invalida ni arma SQL contra columnas inexistentes.
- Paso 9C expone esos campos adicionales en el acordeon real de OC dentro de `01-views/seguimiento_form.php`, manteniendo PDF obligatorio arriba, carga/descarga/reemplazo de PDF sin cambios, `Administrativo`/`Administrador`/`Super Administrador` editables y perfiles tecnicos en solo lectura.
- El pulido visual del acordeon OC mantiene el PDF obligatorio arriba, presenta avisos internos como alert cards compactas, mejora la lectura de contactos/switches y confirma `Anular OC` con SweetAlert2 cuando esta disponible; no cambia permisos, backend ni reglas de PDF.
- En el formulario OC, `Documentacion OC` queda disponible para cargar/reemplazar PDF solo en perfiles con edicion (`Administrativo`, `Administrador`, `Super Administrador`); el resto de las secciones de datos se bloquea funcional y visualmente hasta que exista un PDF guardado o se seleccione un PDF valido en la UI. Al seleccionar o quitar PDF se recalculan `disabled`/`readonly` y overlays sin cambiar permisos; los perfiles tecnicos siguen siempre en solo lectura. El guardado sigue pasando por backend, pero la UI advierte con SweetAlert2 si falta PDF o datos principales minimos.
- En el formulario de Clientes, `04-modelo/partidosModel.php` y `04-modelo/localidadesModel.php` deben devolver siempre un array, incluso sin resultados, para que los selects dependientes de provincia/partido no emitan warnings al editar clientes creados desde OC con ubicacion parcial o sin listas asociadas.
- `04-modelo/presupuestoDocumentosEmitidosEnviosModel.php` genera automaticamente el comentario del evento `Enviado` con los destinatarios `Para` y las `CCO` agregadas manualmente o por seleccion del usuario, excluyendo las copias ocultas configuradas por defecto en el sistema.
- `04-modelo/presupuestoDocumentosEmitidosEnviosModel.php` arma el cuerpo del mail al cliente con saludo formal al equipo de la razon social, adjunta el numero de presupuesto sin repetir el cliente en esa linea y cierra con `Saludos cordiales`.
- El envio de un documento emitido de presupuesto siempre queda auditado en el `Historial de presupuesto` cuando el transporte no falla, aunque el PDF enviado no sea la ultima emision vigente. Solo la ultima emision puede iniciar/impactar el estado comercial `Enviado`; los envios de documentos antiguos se registran como evento historico sin cambiar el estado comercial activo y el modal los marca en rojo. Los circuitos asociados a documentos emitidos anteriores permanecen visibles en gris tenue para conservar trazabilidad sin mezclarlos con el circuito vigente.
- `01-views/configuracion_mail_presupuestos.php` concentra la pantalla de configuracion del mail comercial de presupuestos: el modo activo se cambia desde un switch visual que sigue persistiendo `simulacion` o `smtp` en `modo_envio`, y el backend resuelve el default inicial segun `APP_ENV` definido en `00-config/configIni.php`: ambientes no productivos arrancan en `simulacion` y `production` arranca en `smtp` solo mientras no exista una configuracion personalizada previa.
- `01-views/auditoria_configuracion.php` es el subpanel exclusivo de `Super Administrador` para accesos administrativos sensibles y agrupa `Auditoria`, `Configuracion mail presupuestos`, `Configuracion mail pedido materiales`, `Perfiles`, `Dump` y `Migraciones`. No se muestra como boton/modulo dentro del panel principal; el acceso queda concentrado en los atajos de cabecera existentes para conservar las mismas rutas y opciones de visualizacion sin duplicar el modulo.
- El modulo `Migraciones` registra ejecuciones en la tabla `migraciones`, versionada por `11-migraciones_sql/2026-05-10-A_migraciones_control.sql`; `04-modelo/migracionesModel.php` conserva un fallback centralizado `CREATE TABLE IF NOT EXISTS` solo para bootstrap defensivo del propio panel.
- El login usa `SESION_TIME = 10800` (3 horas) para la sesion por inactividad. La opcion `Recordarme` no guarda contrasenas: crea una cookie HTTP-only con selector/validador y persiste solo el hash del validador en `usuario_remember_tokens` (`11-migraciones_sql/2026-04-29-A_usuario_remember_tokens.sql`); al cerrar sesion se revoca el token actual.
- La configuracion SMTP de presupuestos esta alineada a DonWeb/Ferozo: el frontend sugiere `465` + `SSL`, el host se documenta como `c######.ferozo.com` o `l######.ferozo.com`, y el email remitente debe coincidir con la cuenta autenticada del usuario SMTP.
- La contraseña SMTP ya no debe renderizarse en HTML ni viajar por JSON. `04-modelo/presupuestoMailConfigModel.php` la devuelve vacia al frontend, conserva un placeholder `********` cuando ya existe una guardada y solo la reemplaza si el administrador ingresa una nueva.
- Para guardar o leer la contraseña SMTP de forma protegida, el servidor debe exponer la variable de entorno `MAIL_PRESUPUESTOS_SECRET` o `ADMINTECH_MAIL_SECRET`. Si falta esa clave, AdminTech bloquea el guardado de nuevas contraseñas SMTP para no persistir secretos en claro.
- En DonWeb/Ferozo, si no hay variables de entorno personalizadas, AdminTech tambien puede leer el secreto de credenciales SMTP desde el archivo PHP externo no versionado `/admintech_secrets/mail_secret.php`, ubicado fuera de `/public_html/`. El archivo debe devolver un array con `ADMINTECH_MAIL_SECRET` y el valor debe tener al menos 32 caracteres. Si el archivo no existe, no devuelve un array o no contiene un secreto valido, se mantiene el bloqueo de credenciales. Si el secreto cambia, las contrasenas SMTP cifradas anteriormente pueden quedar ilegibles.
- Ejemplo de estructura del archivo externo, sin guardar secretos reales en el repo:

```php
<?php
return [
    'ADMINTECH_MAIL_SECRET' => 'reemplazar-por-un-secreto-largo-de-al-menos-32-caracteres',
];
```

- `04-modelo/presupuestoDocumentosEmitidosEnviosModel.php` usa PHPMailer por SMTP autenticado, deduplica destinatarios entre `TO`, `CC` y `CCO`, sanea el cuerpo HTML/errores visibles y no marca el presupuesto como enviado si el transporte SMTP falla.
- **PM-MAIL-001:** La configuracion de correo para los pedidos de materiales se administra desde `01-views/configuracion_mail_pedido_materiales.php`, una pantalla exclusiva de `Super Administrador` apoyada en `04-modelo/pedidoMaterialesConfigCorreoModel.php`. La configuracion persiste en `pedido_materiales_config_correo` mediante `11-migraciones_sql/2026-07-12-A_pedido_materiales_config_correo.sql` y define servidor SMTP, remitente, destinatarios `TO`/`CC`/`CCO`, asunto base, cuerpo base y estado activo/inactivo. Las credenciales SMTP no se muestran en pantalla, no viajan por JSON y se almacenan cifradas reutilizando el mismo secreto central (`MAIL_PRESUPUESTOS_SECRET` / `ADMINTECH_MAIL_SECRET` o `/admintech_secrets/mail_secret.php`) ya usado por el mail comercial de presupuestos.
- **PM-MAIL-002:** Los pedidos de materiales confirmados pueden generar un PDF desde backend tomando como fuente `pedido_materiales_pedidos` y `pedido_materiales_pedido_detalles`. El PDF representa el detalle congelado del pedido confirmado, se registra en `pedido_materiales_pedido_documentos`, se guarda bajo `uploads/pedido_materiales/{id_previsita}/pedidos/` y queda preparado para ser adjuntado en PM-MAIL-003. La UI habilita una descarga minima despues de una confirmacion backend correcta. Esta etapa no envia correo.
- **PM-MAIL-003:** Al completar **Realizar pedido**, el sistema envia un correo del pedido de materiales confirmado usando la configuracion activa de `pedido_materiales_config_correo` y adjuntando el PDF backend de PM-MAIL-002. El envio se registra en `pedido_materiales_pedido_envios`, es idempotente por pedido/tipo y evita duplicados: si ya fue enviado, no vuelve a mandar automaticamente; si falla, conserva el error y permite reintento manual. Esta etapa no modifica la confirmacion backend ni el snapshot.
- En esa configuracion de correo de Pedido de Materiales, `smtp_password` se persiste cifrado en un campo `TEXT` para evitar truncamientos del payload protegido antes de una futura integracion con el envio real.
- En la misma configuracion, el puerto SMTP se valida en backend como entero obligatorio entre `1` y `65535`; la UI solo sugiere ese rango con `min`/`max`, pero no hay autocorreccion silenciosa del valor ingresado.
- La pantalla de configuracion de mail de Pedido de Materiales reutiliza el patron visual AdminLTE del panel de Super Administrador y los avisos transitorios del sistema mediante `mostrarExito(...)` / `mostrarError(...)` de `07-funciones_js/funciones.js`; no expone la contrasena ni dispara pruebas SMTP desde la pantalla. El envio real se inicia desde el pedido confirmado mediante PM-MAIL-003.
- `03-controller/presupuestosController.php` renderiza las columnas `Visita` y `Presupuesto` del listado de seguimiento como badges centrados y expone en cada fila `data-estado-visita` y `data-estado-presupuesto` para filtros rapidos sin recargar la grilla.
- En ese mismo listado, las pre-visitas con estado `Cancelada` no deben mostrar accion `Editar`; el frontend tambien respeta esa regla si la fila se actualiza dinamicamente.
- `06-funciones_php/guardar_visita.php` guarda fotos de visita en carpetas fechadas `YYYYMMDD`.
- Para validaciones locales del proyecto ya quedo probado un host Windows con `PHP 8.3 CLI`, `Node.js LTS`, `Composer` en `%LOCALAPPDATA%\Programs\Composer\composer.bat`, `jq`, `Chrome` y `7-Zip`; cuando estas herramientas se agregan por `winget` o modificando el `PATH` del usuario puede hacer falta abrir una terminal nueva para invocarlas sin ruta absoluta.
- En shells sandboxed que solo pueden escribir dentro del workspace, `Composer` puede necesitar `TMP`/`TEMP` apuntando a una carpeta temporal dentro del repo para evitar avisos de escritura sobre `D:\Temp`.
- `07-funciones_js/accordionPresupuesto.js` centraliza el editor enriquecido liviano del detalle de tarea, sincroniza el HTML saneado con el `textarea` oculto, conserva la seleccion al usar la toolbar y transforma HTML pegado con estilos inline a etiquetas seguras; visualmente el editor mantiene una altura controlada, una toolbar gris suave y scroll interno para no empujar el resto de la card.
- `07-funciones_js/accordionPresupuesto.js` y `07-funciones_js/accordionVisita.js` deben mantenerse coordinados: el `textarea.tarea-descripcion` oculto del editor enriquecido del presupuesto comparte clase con la visita, por lo que los handlers viejos de `accordionVisita.js` tienen que quedar acotados a `#accordionTareas` para no sobrescribir el encabezado del presupuesto con `undefined:`. El sanitizado del pegado del editor tambien descarta bloques completos como `style`, `script`, `meta` y markup de Office para evitar que se pegue “codigo” antes del texto, y la sincronizacion durante escritura no renormaliza el HTML visible hasta `blur` para que `Enter` no devuelva el cursor al inicio.
- `07-funciones_js/accordionVisita.js` genera el PDF emitido desde el frontend y para calle/localidad/partido/provincia debe leer primero el `<select>` real y solo usar Select2 como fallback visual; el detalle de cada tarea respeta formato basico saneado como negrita, cursiva, subrayado y listas.
- `01-views/seguimiento_form.php` aplica un ajuste estetico local al editor enriquecido del detalle dentro de la card de tarea del presupuesto: en esta vista el interlineado y el espacio entre bloques se comprimen al maximo estetico acordado para mostrar mas texto visible sin afectar ni el HTML guardado ni los estilos usados al generar el PDF.
- `01-views/seguimiento_form.php` y `07-funciones_js/accordionVisita.js` tambien mantienen coordinado el layout de la card de tarea del presupuesto: desde `md` en adelante, la columna izquierda reparte en mitades el espacio disponible entre el editor de detalle y el bloque de imagenes. La pila vertical de utilidades queda al pie de la columna derecha dentro de `tarea-total`, y `Util real final`, `% Utilidad` y `Subtotal Tarea` comparten el mismo ancho fijo visual que los botones superiores de esa columna para no desalinearse ni desbordar. La barra inferior completa de la card usa todo el ancho con `Guardar tarea` y `Traer tarea` a la izquierda; a la derecha, los impuestos grises viven en una subfila flexible pegada al borde del `Subtotal Tarea`, y ese `Subtotal Tarea` reserva su propia columna fija alineada exactamente debajo de la pila de utilidades, con la misma separacion vertical que existe entre los botones de la pila superior, con la misma altura visual fija que los botones grises de esa fila y con los botones grises apenas mas compactos para conservar aire sin romper la fila. En mobile siguen apilados con altura automatica.

## Actualizacion de precios en Presupuesto

### Indicadores de vigencia en el panel de modulos

- El boton `Tipos de Jornales` en `01-views/panel.php` muestra tres minicards con los totales actuales de jornales clasificados por vigencia, calculados dinamicamente al cargar la pantalla.
- Los totales se obtienen con una sola consulta agregada sobre `tipo_jornales` usando `UNIX_TIMESTAMP` para garantizar el mismo criterio de dias completos de 24 horas que usa el listado.
- Universo: registros con `jornal_estado != 'eliminado'`, identico al filtro `sinEliminados` del listado.
- Rangos: `0-22 dias completos` → Vigentes (verde), `23-30 dias completos` → Proximas a vencer (amarillo), `31+ dias completos` → Desactualizadas (rojo). Fechas nulas, futuras o con `updated_at IS NULL` quedan excluidas de los tres totales.
- Origen del dato: `tipo_jornales.updated_at`, renovado por MySQL `ON UPDATE CURRENT_TIMESTAMP` y por los circuitos de confirmacion de precios desde Presupuesto.
- Cada indicador se muestra unicamente cuando su total es mayor que cero; los indicadores con total cero no se renderizan. Si los tres totales son cero, la segunda fila queda vacia sin elementos visibles ni espacios reservados.
- La funcion `modGetTotalesVigenciaJornales()` vive en `04-modelo/vigenciaCatalogosModel.php` y es invocada desde `panel.php` solo para los perfiles que tienen acceso al modulo.

### Indicadores de vigencia en el panel — minicards clickeables

- El boton `Materiales` y el boton `Tipos de Jornales` en `01-views/panel.php` muestran indicadores de vigencia clickeables que abren el listado correspondiente con el filtro ya aplicado.
- Los totales se obtienen con una sola consulta agregada usando `UNIX_TIMESTAMP`. Cada indicador se muestra solo cuando su total es mayor que cero.
- **Minicards clickeables:** al hacer clic sobre un indicador de vigencia del panel, el listado se abre filtrado exclusivamente por esa categoría de vigencia. El clic sobre el resto del botón (título, ícono) abre el listado completo sin filtro.
- **Parámetro de URL:** `vigencia`. Valores aceptados: `desactualizada`, `proxima_vencer`, `vigente`. Cualquier otro valor (ausente, vacío, manipulado) abre el listado sin filtro.
- **URLs filtradas — Materiales:**
  - `materiales_listado.php?vigencia=desactualizada`
  - `materiales_listado.php?vigencia=proxima_vencer`
  - `materiales_listado.php?vigencia=vigente`
- **URLs filtradas — Jornales:**
  - `jornales_listado.php?vigencia=desactualizada`
  - `jornales_listado.php?vigencia=proxima_vencer`
  - `jornales_listado.php?vigencia=vigente`
- La funcion `modGetTotalesVigenciaMateriales()` vive en `04-modelo/vigenciaCatalogosModel.php`; usa `COALESCE(log_edicion, log_alta)` para clasificar todos los materiales no eliminados. La funcion `modGetTotalesVigenciaJornales()` vive en el mismo archivo.
- El CSS de ancho fijo usa la clase `modulo-vigencia-indicador`; los indicadores clickeables agregan `cursor: pointer` y `opacity: 0.85` al pasar el mouse (via `[data-vigencia-href]`). No hay subrayados, bordes ni animaciones adicionales.

### Filtro de vigencia en los listados

- Los listados `jornales_listado.php` y `materiales_listado.php` aceptan el parámetro GET `vigencia` para filtrar la columna Vigencia al cargar.
- El parámetro se valida en PHP contra la lista blanca `['desactualizada', 'proxima_vencer', 'vigente']`. Un valor inválido o ausente no aplica ningún filtro.
- El filtro actúa exclusivamente sobre la columna Vigencia mediante `$.fn.dataTable.ext.search` (DataTables orthogonal data `data-search` en el `<td>`). No afecta otras columnas ni la búsqueda global.
- El campo `Buscar` visible muestra el texto del estado al cargar con filtro (`Desactualizada`, `Próxima a vencer`, `Vigente`).
- **Quitar el filtro:** cuando el filtro está activo aparece el botón `Quitar filtro` junto al buscador. Al pulsarlo: se elimina el filtro interno, se limpia el buscador, se muestran todos los registros desde la página 1 y se elimina `?vigencia=...` de la URL mediante `history.replaceState`. Una recarga posterior carga el listado completo.
- **Edición manual del buscador:** al escribir o borrar en el campo `Buscar`, un listener de captura desactiva el filtro de vigencia, elimina `?vigencia=...` de la URL y remueve el botón `Quitar filtro`, antes de que DataTables procese el input como búsqueda global normal. Borrar todo muestra todos los registros.
- Cuando no hay parámetro `vigencia` (o es inválido): no se muestra el botón, el buscador funciona normalmente y la URL no se modifica.
- Las exportaciones (CSV, Excel, PDF, etc.) respetan el filtro activo y exportan solo las filas visibles.

### Fecha de actualizacion de jornales

- El listado `01-views/jornales_listado.php` muestra `tipo_jornales.updated_at` como `Última actualización`, después de `Estado`, con formato `d/m/Y H:i:s` y `-` cuando el dato es nulo o inválido. La columna contiene solamente la fecha y DataTables inicia ordenándola en forma cronológica ascendente, de la fecha más antigua a la más reciente.
- `updated_at` representa la última modificación del registro: MySQL lo renueva mediante `ON UPDATE CURRENT_TIMESTAMP` en la edición general del jornal y los circuitos de confirmación de precios desde Presupuesto lo escriben explícitamente con `NOW()` al renovar `jornal_valor`.
- La celda conserva el valor SQL `Y-m-d H:i:s` en `data-order` para que DataTables ordene cronológicamente aunque presente la fecha en formato local.
- La columna independiente `Vigencia`, ubicada entre `Última actualización` y `Acciones`, muestra una minicard de dos líneas para toda fecha válida no futura: verde `Vigente` entre 0 y 22 días completos, amarilla `Próxima a vencer` entre 23 y 30, y roja `Desactualizada` desde 31 días. Fechas futuras, nulas, vacías o inválidas dejan Vigencia vacía. Las tres minicards comparten estructura y altura compacta para no modificar la altura normal de la fila; el cálculo mantiene segundos transcurridos divididos por 86400 en la zona `America/Argentina/Buenos_Aires`. Las exportaciones mantienen la fecha y la vigencia en columnas separadas.

### Fecha de referencia de materiales

- El listado `01-views/materiales_listado.php` muestra la columna `Fecha de referencia` después de `Estado`. Formato `d/m/Y H:i:s`; muestra `-` cuando ninguna fecha disponible es válida. DataTables ordena por esta columna cronológicamente ascendente, de la más antigua a la más reciente.
- El listado presenta 9 columnas visibles: `ID`, `Producto`, `Contenido`, `Unidades`, `Precio U.V.`, `Estado`, `Fecha de referencia`, `Vigencia`, `Acciones`. Las columnas `Marca`, `Unidad de venta`, `Unidad`, `Rendimiento` y `Descripción` fueron retiradas de la presentación visual; esos campos siguen disponibles en la base de datos y en los formularios.
- **Prioridad de fecha de referencia:** 1) `log_edicion` si es válida y no futura; 2) `log_alta` como respaldo cuando `log_edicion` es NULL. Materiales nunca editados usan su fecha de alta. Si ambas son nulas o inválidas, la celda muestra `-` y Vigencia queda vacía sin minicard.
- `log_alta` es `TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP`: MySQL lo completa automáticamente en el INSERT. Nunca se modifica en ediciones ni por el circuito de confirmación de precios.
- `log_edicion` es `TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP`: se actualiza en cada edición del registro y el circuito de confirmación de precios lo escribe explícitamente con `NOW()`.
- La celda conserva el valor SQL `Y-m-d H:i:s` en `data-order` para que DataTables ordene cronológicamente aunque presente la fecha en formato local.
- La columna `Vigencia` muestra minicard de dos líneas: verde `Vigente` (0-22 dias), amarilla `Próxima a vencer` (23-30 dias), roja `Desactualizada` (31+ dias). La minicard se calcula sobre la misma fecha de referencia.
- Los indicadores del botón Materiales en el panel usan `COALESCE(log_edicion, log_alta)` en la consulta de `modGetTotalesVigenciaMateriales()` (`04-modelo/vigenciaCatalogosModel.php`), garantizando consistencia exacta entre listado y panel: la fecha mostrada en el listado es la misma usada para contabilizar el indicador.
- La lógica de selección de fecha de referencia y construcción de celdas vive en `construirCeldaActualizacionMaterial()` dentro de `03-controller/materialesController.php`.
- Materiales sin ninguna fecha válida: no se clasifican ni se contabilizan en el panel.

### Circuito PHP de presupuestos existentes

- Cada linea conserva un snapshot historico independiente: materiales usan `precio_unitario_usado` y `log_edicion`; jornales usan `valor_jornal_usado` y `updated_at_origen`. El catalogo maestro mantiene por separado `materiales.precio_unitario`/`COALESCE(log_edicion, log_alta)` y `tipo_jornales.jornal_valor`/`updated_at`.
- El SweetAlert rojo general se mantiene al abrir el accordion. La resolucion individual comienza con `focusin` sobre un precio rojo y `readonly`: primero consulta `funcion=obtenerContextoPrecioPresupuesto` y luego presenta un SweetAlert2 contextual, sin persistir por foco, Enter ni blur.
- El backend clasifica cuatro escenarios: mismo precio/catalogo vigente, mismo precio/catalogo vencido, distinto precio/catalogo vigente y distinto precio/catalogo vencido. Segun la eleccion ejecuta `SINCRONIZAR_SNAPSHOT_DESDE_CATALOGO`, `APLICAR_CATALOGO_AL_SNAPSHOT`, `CONFIRMAR_CATALOGO_Y_SINCRONIZAR` o `ACTUALIZAR_CATALOGO_Y_SNAPSHOT` mediante `funcion=confirmarPrecioPresupuesto`.
- Sincronizar o aplicar un catalogo vigente modifica exclusivamente el snapshot de la linea intervenida. Confirmar vigencia o ingresar un precio nuevo modifica explicitamente el catalogo y despues esa unica linea; nunca renueva en bloque otras apariciones del mismo material o jornal.
- La operacion recalcula `subtotal_fila`, no modifica la cabecera ni el estado comercial y solo cambia rojo a verde despues de releer los valores persistidos.
- La escritura recibe precio y fecha esperados de snapshot y catalogo, vuelve a leerlos bajo las protecciones disponibles y responde HTTP `409` si otro usuario los modifico desde que se abrio el SweetAlert.
- El guardado completo valida todos los catalogos antes de eliminar lineas: preserva snapshots historicos existentes sin modificacion de importe, valida contra catalogo las lineas nuevas o modificadas y conserva las fechas de origen correspondientes.
- Como el guardado recrea lineas, la respuesta incluye el mapeo de IDs nuevos y `07-funciones_js/accordionPresupuesto.js` actualiza `data-id-ptm` y `data-id-ptmo` en el DOM; para el primer guardado dinamico, sin IDs anteriores, usa el orden estable de la respuesta y de las filas como fallback.

### Circuito dinamico generado desde Visita

- Los precios vencidos del presupuesto generado dinamicamente se consultan con `funcion=obtenerContextoPrecioCatalogoPresupuestoDinamico` al recibir foco y se resuelven con `funcion=confirmarPrecioCatalogoPresupuestoDinamico` desde un SweetAlert2.
- Este circuito actualiza solo el catalogo porque todavia no existen `id_presupuesto`, `id_ptm` ni `id_ptmo`: permite confirmar el importe actual o ingresar expresamente uno nuevo y valida precio/fecha esperados antes de escribir.
- Al terminar cada generacion explicita, el circuito dinamico reutiliza el resumen y el Sweet general compartidos y consume el aviso inmediatamente, antes de que pueda quedar pendiente un `shown.bs.collapse`. Un token local por generacion impide duplicados; las aperturas manuales posteriores conservan su aviso normal.
- En mano de obra, el porcentaje de utilidad global es independiente del `% Extra` de cada jornal. Si el campo de utilidad queda vacio, el calculo historico aplica el valor por defecto de `100%`: el subtotal visible de Mano de Obra incluye la suma base de las lineas, la utilidad calculada y `Otros`. La utilidad tambien alimenta `Subtotal Util. MO.`, el total de tarea y sus indicadores comerciales.
- El boton Guardar dinamico delega en `window.presupuestoGuardar()` cuando esta disponible. El handler antiguo queda solo como fallback y ya no puede ejecutar un segundo guardado ni reactivar el boton desde su `finally`; el estado final se resuelve con la rutina central de dirty/vencidos.
- Ya no usa `simpleUpdateInDB()` para materiales ni jornales de presupuesto dinamico.
- El guardado posterior crea los snapshots desde el catalogo validado y persiste las fechas actuales de origen.

### UX y reglas de botones

- Rojo (`bg-danger`) indica precio vencido resoluble por SweetAlert2; el input permanece `readonly`. Verde (`bg-success`) indica precio vigente confirmado o vigente por fecha.
- La advertencia de valores desactualizados se muestra al abrir el accordion Presupuesto o al cargarlo ya abierto, no durante foco, input, Enter, blur ni revalidaciones posteriores.
- En cada apertura, el aviso vuelve a contar en el DOM solamente las filas que conservan `precio-unitario bg-danger` o `valor-jornal bg-danger`, informa materiales, jornales y total con singular/plural, y no aparece cuando el total es cero.
- Los handlers individuales usan `focusin` con namespace y bloquean SweetAlerts y solicitudes duplicadas. Cancelar quita el foco y evita la reapertura inmediata.
- El handler `focusin` del presupuesto PHP exige los atributos reales de snapshot (`data-id-presupuesto` y `data-id-ptm`/`data-id-ptmo`); de ese modo no intercepta precios del circuito dinamico ni abre una inconsistencia antes de su Sweet contextual.
- La revalidacion posterior al aviso inicial es silenciosa: editar detalle, cantidades, porcentajes o imagenes, resolver/cancelar un precio y recalcular no vuelven a mostrar el SweetAlert rojo general.
- Guardar depende del estado dirty y de los bloqueos comerciales/workflow, no de la vigencia: con cambios locales puede persistir parcialmente el borrador aunque queden precios rojos. Generar documento exige presupuesto limpio, todos los precios vigentes y ausencia de bloqueos adicionales.
- La matriz de acciones es unica para ambos circuitos: sin cambios y con vencidos, ambos botones quedan deshabilitados; con cambios, Guardar queda habilitado y Generar documento deshabilitado, haya o no vencidos; sin cambios ni vencidos, Guardar queda deshabilitado y Generar documento habilitado. Los bloqueos comerciales o de workflow tienen prioridad y deshabilitan ambas acciones.

### Riesgo tecnico

- `materiales` sigue usando motor MyISAM, por lo que no hay atomicidad ACID completa sobre ese catalogo.
- Para materiales se usa `GET_LOCK()` cooperativo, relectura y compensacion compare-and-set cuando corresponde; el lock solo coordina consumidores que respeten el mismo convenio.
- Una caida abrupta o un escritor que ignore el advisory lock conserva riesgo residual: la compensacion compare-and-set es de mejor esfuerzo, no atomicidad ACID completa.
- `tipo_jornales` y los snapshots de presupuesto operan dentro del comportamiento transaccional disponible para sus tablas.
- `previsitas` tambien mantiene una ventana residual de concurrencia por su motor actual; los flujos reducen el riesgo con validaciones previas y relecturas.
- Se recomienda migrar `materiales` y `previsitas` a InnoDB en una etapa futura para cerrar la brecha transaccional.

- `07-funciones_js/presupuestosAcciones.js` concentra el modal `Historial de presupuesto`: consume el endpoint `obtenerHistorialComercialPresupuesto`, renderiza las acciones disponibles en filas separadas como el diseno original del modal, deja la tabla simplificada en `Fecha`, `Usuario`, `Accion` y `Comentarios`, y antes de ejecutar una accion del modal abre un SweetAlert con textarea para capturar el comentario manual de esa accion. La accion `Reabrir` se muestra solo cuando el estado actual queda en `Cancelado` o `Rechazado` y el usuario tiene permisos, mientras que `OC` se muestra solo cuando el estado comercial actual queda en `Aprobado`, se pinta en verde y por ahora solo abre una alerta de funcionalidad en desarrollo, sin registrar movimientos en el historial. Ese mismo archivo tambien mantiene sincronizado el listado: cuando el estado pasa a `Aprobado`, `Rechazado` o `Cancelado`, desaparece el icono `Editar` y el motivo del bloqueo queda en el tooltip de `Visualizar`; al `Reabrir`, `Editar` vuelve a mostrarse. Como ese alert vive encima de un modal Bootstrap, libera temporalmente `focusin.bs.modal` mientras el textarea esta abierto y restaura el focus trap al cerrarlo. Al cerrar el modal principal tambien se limpian los ids cacheados para evitar contexto residual entre aperturas.
- `01-views/seguimiento_de_obra_listado.php`, `03-controller/presupuestosController.php` y `04-modelo/presupuestosModel.php` hacen que el listado arranque cargando desde SQL solo `30 dias` sobre `Ingreso` y que la botonera de tiempo (`15 dias`, `30 dias`, `Trimestre`, `Semestre`, `Año`) recargue la grilla por AJAX contra backend en lugar de filtrar solo lo ya cargado en memoria; los filtros rapidos de `Visita` y `Presupuesto` corren sobre la instancia actual de DataTables y ahora se mantienen por separado para poder combinarse entre si, mientras que `Todos` deja de bajar toda la base por defecto: la grilla queda vacia hasta que `Buscar` tenga al menos 3 caracteres, momento en que la consulta global pasa a SQL usando ese termino. Si `Todos` sigue activo pero se prende al menos un filtro rapido, la vista ya no sale de ese modo ni vuelve a un rango temporal: recarga por AJAX todo el subconjunto que coincide con esos filtros rapidos, y desde ahi `Buscar` vuelve a comportarse como filtro cliente sobre esa grilla ya acotada; al apagar el ultimo filtro rapido, `Todos` conserva su modo original y `Buscar` vuelve a consultar toda la base. La recarga AJAX del listado tambien invalida respuestas viejas y aborta solicitudes pendientes para que clics rapidos entre rangos o cambios de busqueda no dejen visible un resultado desactualizado, y cada reconstruccion de la grilla vuelve a pasar por una unica rutina que restablece la busqueda cliente y reaplica los filtros rapidos antes del redraw para no perder resultados al cambiar de rango con filtros activos. En modo `Todos`, el input `Buscar` ya no debe vaciarse durante esas reconstrucciones: la vista restaura el valor visible y, si el usuario estaba tipeando, tambien devuelve foco y cursor al nuevo input de DataTables. El aviso para `Todos` ya no usa `SweetAlert`: se inyecta inline dentro del bloque central del toolbar de DataTables, justo entre `Mostrar` y `Buscar`, y se prende o apaga simplemente al activar o desactivar ese modo. Importante: el despacho AJAX directo de `03-controller/presupuestosController.php` debe ejecutarse al final del archivo, despues de que PHP haya corrido los bloques `if (!function_exists(...))` que declaran helpers usados por `poblarDatableAll()`; si se lo deja arriba, los cambios de rango y `Todos + Buscar` fallan con `Fatal error` y el frontend aparenta erróneamente que no hay datos. El listado ahora tambien muestra una alerta visible si una recarga AJAX falla, en vez de vaciar la tabla en silencio.
- `01-views/seguimiento_de_obra_listado.php`, `03-controller/presupuestosController.php`, `04-modelo/presupuestoGeneradoModel.php` y `dist/css/custom.css` agregan la columna visible `Requerimiento tecnico` del listado de seguimiento alimentada desde `previsitas.requerimiento_tecnico`; el texto visible usa la misma regla corta del presupuesto (primer delimitador entre punto, coma, guion medio, asterisco o dos puntos; si no aparece ninguno, primeras 12 palabras), se muestra en sentence case (todo minusculas salvo la primera letra) solo despues de intentar reparar bytes en `Windows-1252`/`ISO-8859-1` y mojibake clasico para no degradar registros historicos, la busqueda general conserva el texto completo mediante `data-search`, las primeras cuatro columnas del cuerpo de la grilla usan una tipografia apenas mas compacta para recuperar ancho con `ID` en negrita, `ID`/`Ingreso`/`CUIT` tienen tambien menor ancho asignado y padding lateral mas chico con `nowrap`, y `Fecha`/`Hora` quedaron mas compactas con menor ancho asignado, `nowrap` y padding lateral reducido.
- `07-funciones_js/presupuestosAcciones.js` actualiza dinamicamente la etiqueta de la columna `Presupuesto` resolviendo el indice por encabezado visible, no por posicion fija, para que cambios como `Requerimiento tecnico` no desplacen el badge hacia `Hora` despues de un envio real.
- `01-views/seguimiento_form.php` renderiza el encabezado del accordion de presupuesto y el template que lo recrea; el bloque `Intervino` queda en una sola linea en escritorio y en pantallas angostas baja completo a una nueva fila para no cortar la hora.
- `01-views/seguimiento_form.php` y `04-modelo/presupuestosGuardarModel.php` manejan la direccion de pre-visita como domicilio estructurado por catalogos (`provincia_visita`, `partido_visita`, `localidad_visita`, `calle_visita`, `altura_visita`, `cp_visita`) y `04-modelo/presupuestosModel.php` la vuelve a resolver con joins contra provincias/partidos/localidades/calles; ademas, al cambiar el `CUIT` puede copiar el domicilio fiscal del cliente existente al bloque de visita usando `existInDB` + `dataByIdCalleLocalidad`. Desde abril de 2026 ese autocompletado ya no depende de demoras fijas entre selects: espera a que carguen partido/localidad/calle antes de seleccionarlos, copia `cp_visita` directamente desde `clientes.dirfis_cp`, el helper PHP del domicilio devuelve aliases explicitos (`calle`, `localidad`, `partido`, `provincia`) para evitar `undefined` en el modal, `razon_social` ahora ofrece sugerencias nativas con `datalist` usando clientes no eliminados en formato `RAZON SOCIAL | CUIT` y, si se elige una coincidencia exacta, reutiliza el mismo flujo de confirmacion para copiar `cuit` y domicilio, la alerta visual de “ACTUALIZANDO CAMPOS” se redujo a 1.2 segundos para no dar sensacion de bloqueo, el toast informativo de esa vista ahora usa fondo mas opaco, contraste reforzado y barra de progreso visible con `toastr.options.progressBar = true` y un timeout levemente mayor (`2600ms`), el encabezado verde de la pre-visita se sincroniza en vivo con `razon_social` para no seguir mostrando el cliente anterior si el usuario lo cambia, y al cambiar `estado_visita`, si `fecha_visita` esta vacia o quedo anterior a hoy, el formulario la mueve automaticamente a la fecha actual para evitar validaciones tardias por una fecha vencida.
- `01-views/obras_form.php` registra ubicacion de obra con Google Maps Places y solo persiste `obra_lat` y `obra_lon` junto con los datos basicos de la obra; hoy no guarda una direccion estructurada equivalente ni reutiliza el circuito de cliente. Por eso, una adaptacion de pre-visita "como obras" no es un reemplazo directo del modelo actual sino, como minimo, una capa adicional de ayuda/autocompletado o una migracion de datos.
- `09-adjuntos/previsita/` contiene adjuntos operativos de la pre-visita y no debe versionarse; el repo solo conserva un `.gitkeep`.
- Actualizacion abril 2026: en `01-views/seguimiento_form.php` la sugerencia de `razon_social` ya no usa el popup nativo del navegador; ahora renderiza un desplegable propio con estilo del sistema, filtro por razon social o CUIT, navegacion con teclado y seleccion por click para evitar el tooltip oscuro del `datalist`.
- Actualizacion abril 2026: la confirmacion de cliente reutiliza el mismo modal, pero el titulo ahora cambia segun el origen del dato: desde `CUIT` mantiene `CLIENTE YA REGISTRADO` y desde la sugerencia de `razon_social` muestra `DATOS DEL CLIENTE`.
- Actualizacion abril 2026: al confirmar un cliente sugerido desde `razon_social`, la vista cierra el desplegable, desenfoca ese campo y mueve el foco a `contacto_obra` para que no quede reabierta la sugerencia sobre el valor ya aplicado.
- Ajuste abril 2026: el reenfoque posterior al autocompletado de cliente se programa para despues del alert temporal `ACTUALIZANDO CAMPOS`, evitando que SweetAlert devuelva el foco a `razon_social` al cerrarse.
- Ajuste abril 2026: el modal de confirmacion de cliente ahora intenta obtener el domicilio expandido por `id_cliente` desde `04-modelo/clientesModel.php::modGetClientesById` antes de recurrir a `dataByIdCalleLocalidad`, porque hay clientes con domicilio correcto en base para los que la reconstruccion auxiliar podia fallar aunque la vista luego completara bien los selects.
- Ajuste abril 2026: en `01-views/aeo_listado.php`, el objeto JS `usuarioLogueado` expone solo `id_usuario`. Las acciones del AEO solo necesitan ese dato y asi se evita que valores de sesion con encoding invalido rompan el `json_encode` e impidan la inicializacion de DataTables, sus botones de exportacion, busqueda y selector de registros.
- Ajuste abril 2026: el DataTables del AEO usa textos y botones definidos localmente en espanol, igual que seguimiento, para no depender del JSON remoto de DataTables. El navbar refresca `nombres`, `apellidos` y `perfil` desde `usuarios` cuando `conectaDB()` esta disponible y escapa el texto como UTF-8, evitando sesiones antiguas con caracteres rotos como la `ñ` en `Guiñazu`.

## Migracion SQL requerida por ambiente

- Archivo versionado: `11-migraciones_sql/2026-04-19-A_previsita_documentos.sql`
- Objetivo: crear la tabla hija `previsita_documentos` para soportar multiples adjuntos por pre-visita y migrar los valores historicos de `previsitas.doc_previsita` sin mover archivos legacy. En ambientes donde `previsitas` siga en `utf8mb4_general_ci`, la migracion ya fuerza `previsita_documentos` a esa misma collation antes de comparar rutas para evitar el error `Illegal mix of collations`.

```sql
CREATE TABLE IF NOT EXISTS previsita_documentos (
    id_documento_previsita INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_previsita INT UNSIGNED NOT NULL,
    nombre_archivo VARCHAR(255) NOT NULL,
    nombre_archivo_original VARCHAR(255) DEFAULT NULL,
    ruta_archivo VARCHAR(500) NOT NULL,
    mime_type VARCHAR(100) DEFAULT NULL,
    tamano_bytes BIGINT UNSIGNED DEFAULT NULL,
    id_usuario_alta INT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_documento_previsita),
    KEY idx_previsita_documentos_previsita (id_previsita),
    KEY idx_previsita_documentos_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE previsita_documentos
CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

INSERT INTO previsita_documentos (
    id_previsita,
    nombre_archivo,
    nombre_archivo_original,
    ruta_archivo,
    mime_type,
    tamano_bytes,
    id_usuario_alta,
    created_at
)
SELECT
    p.id_previsita,
    p.doc_previsita,
    p.doc_previsita,
    CONCAT('09-adjuntos/previsita/', p.doc_previsita),
    'application/pdf',
    NULL,
    p.log_usuario_id,
    COALESCE(p.log_edicion, p.log_alta, NOW())
FROM previsitas AS p
LEFT JOIN previsita_documentos AS pd
    ON pd.id_previsita = p.id_previsita
   AND CONVERT(pd.ruta_archivo USING utf8mb4) = CONVERT(CONCAT('09-adjuntos/previsita/', p.doc_previsita) USING utf8mb4)
WHERE CHAR_LENGTH(TRIM(COALESCE(p.doc_previsita, ''))) > 0
  AND pd.id_documento_previsita IS NULL;
```

- Verificacion sugerida:

```sql
SHOW TABLES LIKE 'previsita_documentos';
SELECT id_previsita, ruta_archivo FROM previsita_documentos ORDER BY id_documento_previsita DESC LIMIT 10;
```

- Archivo versionado: `11-migraciones_sql/2026-04-21-A_orden_detalle_visita_presupuesto.sql`
- Objetivo: agregar `orden` a materiales/mano de obra de visita y presupuesto, backfillear el orden historico, alinear presupuestos existentes contra el orden de la visita cuando coinciden por material/jornal, y recalcular los subtotales de mano de obra usando `operarios x dias x valor_jornal`.

```sql
ALTER TABLE visita_tarea_material ADD COLUMN orden INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE visita_tarea_mano_obra ADD COLUMN orden INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE presupuesto_tarea_material ADD COLUMN orden INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE presupuesto_tarea_mano_obra ADD COLUMN orden INT UNSIGNED NOT NULL DEFAULT 0;
```

- Verificacion sugerida:

```sql
SHOW COLUMNS FROM visita_tarea_material LIKE 'orden';
SHOW COLUMNS FROM visita_tarea_mano_obra LIKE 'orden';
SHOW COLUMNS FROM presupuesto_tarea_material LIKE 'orden';
SHOW COLUMNS FROM presupuesto_tarea_mano_obra LIKE 'orden';
SELECT COUNT(*) FROM visita_tarea_material WHERE orden = 0;
SELECT COUNT(*) FROM visita_tarea_mano_obra WHERE orden = 0;
SELECT COUNT(*) FROM presupuesto_tarea_material WHERE orden = 0;
SELECT COUNT(*) FROM presupuesto_tarea_mano_obra WHERE orden = 0;
```

- Archivo versionado: `11-migraciones_sql/2026-04-11-A_presupuesto_historial_comercial_comentarios.sql`
- Consulta a ejecutar una sola vez en cada ambiente si `presupuesto_historial_comercial` todavia no tiene la columna `comentarios`:

```sql
ALTER TABLE presupuesto_historial_comercial
ADD COLUMN comentarios TEXT NULL AFTER estado_resultante;
```

- Verificacion sugerida:

```sql
SHOW COLUMNS FROM presupuesto_historial_comercial LIKE 'comentarios';
```

- Archivo versionado: `11-migraciones_sql/2026-04-12-A_presupuesto_historial_comercial_reabierto.sql`
- Consulta a ejecutar una sola vez en cada ambiente para agregar `reabierto` al `ENUM accion` del historial comercial:

```sql
ALTER TABLE presupuesto_historial_comercial
MODIFY accion ENUM(
    'enviado',
    'recibido',
    'resolicitado',
    'aprobado',
    'rechazado',
    'cancelado',
    'llamado',
    'mail_contacto',
    'mensaje_contacto',
    'pendiente_respuesta',
    'respondio',
    'reabierto'
) NOT NULL;
```

## Reglas del PDF emitido de presupuesto

- Las condiciones generales de ECOTECHOS S.R.L. se mantienen en `condicionesPresupuestoHtml` dentro de `07-funciones_js/accordionVisita.js`. Empiezan en una página nueva después del resumen y el total, y continúan con la paginación y numeración del presupuesto.
- La forma de pago indicada en las condiciones generales es 40% de anticipo y certificaciones por avance de obra.
- Toda nueva emisión usa las condiciones vigentes, incluso cuando se genera a partir de un presupuesto anterior. La visualización, la descarga y el reenvío de una emisión existente usan el PDF que se guardó al emitirla.

- El titulo de cada tarea se toma desde la descripcion visible de la tarea en el presupuesto.
- El titulo corta en el primer delimitador que aparezca entre punto, coma, guion medio, asterisco o dos puntos.
- El delimitador encontrado no se conserva: se reemplaza por un punto final.
- Si no aparece ninguno de esos delimitadores, el titulo usa las primeras 12 palabras y agrega `...`.
- El detalle no muestra la etiqueta `Detalle:` y excluye el tramo de texto usado para construir el titulo.
- Si el detalle tiene HTML enriquecido, el PDF conserva ese formato solo en el cuerpo del detalle; la construccion del titulo sigue basandose en el texto plano con las reglas anteriores.
- Si al comienzo del detalle quedan espacios o delimitadores usados por la regla del titulo, se eliminan hasta llegar a la primera palabra o a otro simbolo valido.
- La fila `Otros` no se muestra en el PDF emitido, pero sus valores no se eliminan del calculo ni de los subtotales mostrados.
- Las primeras dos imagenes de cada tarea se muestran dentro de la misma pagina de la tarea, de a dos por fila, respetando proporcion.
- Cada una de esas dos imagenes no debe exceder el 50% del ancho util de la hoja ni la altura disponible que queda en la pagina despues del contenido de la tarea.
- Desde la tercera imagen en adelante se generan paginas extra para la misma tarea, sin texto, en una grilla de hasta cuatro bloques por pagina y manteniendo proporcion.
- La descripcion del encabezado del PDF normaliza espacios alrededor de signos de puntuacion para respetar mejor la ortografia visual.
- El titulo se renderiza en mayusculas, en negrita y sin subrayado.
- Esa misma regla de resumen tambien se reutiliza en los encabezados visuales de tarea y en la columna `Descripcion` del listado de seguimiento.

## Levantar el entorno local

### Requisitos

- Docker Desktop o Docker Engine con Compose
- Puerto `8080` libre para Apache
- Puerto `3306` libre para MySQL

### 1. Crear `docker-local/.env`

Crear el archivo `docker-local/.env` con un contenido similar a este:

```env
MYSQL_ROOT_PASSWORD=root
MYSQL_DATABASE=techos
MYSQL_USER=root
TZ=America/Argentina/Buenos_Aires
```

### 2. Iniciar contenedores

Desde `docker-local/`:

```bash
docker compose up --build -d
```

Servicios definidos:

- `web`: Apache + PHP 8.1
- `db`: MySQL 5.7

### 3. Abrir la aplicacion

La app no esta montada como docroot directo del contenedor, sino bajo `/admintech`.

Ruta local de acceso:

```text
http://localhost:8080/admintech/01-views/login.php
```

Conexion local a MySQL:

- Host: `127.0.0.1`
- Puerto: `3306`
- Base: `techos`
- Usuario: `root`
- Password: el definido en `docker-local/.env`

### 4. Detener el entorno

```bash
docker compose down
```

## Base de datos

### Lo que hace Docker al iniciar

El archivo `docker-local/mysql/init/01-create-db.sql` solo crea la base `techos` con `utf8mb4`. No crea automaticamente todo el esquema funcional del sistema.

### Flujo recomendado para dejar una base utilizable

1. Levantar Docker para crear la base vacia.
2. Importar un dump base aprobado por el equipo o una copia local de referencia.
3. Aplicar las migraciones de `11-migraciones_sql/` en orden cronologico.
4. Ejecutar scripts de `12-scripts_operativos_sql/` solo cuando correspondan a una necesidad puntual.

### Verificacion rapida de importacion local

Si despues de importar una copia aparece un error como `Table 'techos.previsitas' doesn't exist`, primero confirmar que el dump base cargo el esquema completo y no solo tablas aisladas. El listado de seguimiento depende de la tabla base `previsitas`; las migraciones versionadas del repo son incrementales y no reemplazan el dump base completo.

```sql
SELECT TABLE_SCHEMA, COUNT(*) AS tablas
FROM INFORMATION_SCHEMA.TABLES
WHERE TABLE_SCHEMA = 'techos'
GROUP BY TABLE_SCHEMA;

SHOW TABLES LIKE 'previsitas';
SHOW TABLES LIKE 'presupuestos';
```

En Docker local puede ejecutarse con:

```bash
docker exec admintech-db mysql -uroot -proot -D techos -e "SHOW TABLES LIKE 'previsitas'; SHOW TABLES LIKE 'presupuestos';"
```

### Convenciones actuales

- Las migraciones usan prefijos de fecha tipo `YYYY-MM-DD`.
- Hay scripts consolidados y scripts de continuacion; revisar dependencias antes de correrlos.
- El codigo local usa `APP_ENV=development` desde `docker-local/docker-compose.override.yml`.

## Configuracion y entorno

- `00-config/configIni.php` define comportamiento distinto para `development` y `production`.
- En Docker local, el host de base esperado es `db`.
- El login local publica la sesion con una base URL que asume la carpeta `/adminTech/`; si se cambia el nombre o la ruta publicada, conviene revisar ese comportamiento.

## Flujo de trabajo recomendado

- Cambios de interfaz: revisar `01-views/`, `07-funciones_js/`, `dist/` y `05-plugins/`.
- Cambios de logica de negocio: revisar `03-controller/`, `04-modelo/` y `06-funciones_php/`.
- Cambios de base de datos: agregar migracion nueva en `11-migraciones_sql/`.
- Cambios operativos puntuales: documentarlos y separarlos en `12-scripts_operativos_sql/`.

## Comandos utiles

Desde `docker-local/`:

```bash
docker compose ps
docker compose logs -f web
docker compose logs -f db
docker compose exec web bash
docker compose exec db mysql -uroot -p
```

## Estado actual del proyecto

- No se detectaron tests automatizados ni un pipeline de CI documentado dentro del repo.
- La verificacion hoy parece ser principalmente manual.
- Existen cambios SQL recientes en `11-migraciones_sql/`, por lo que conviene revisar el estado del working tree antes de hacer merges o deploys.

### Pantalla de modulos

- La vista activa se construye en `01-views/panel.php` con bloques `info-box` de AdminLTE y visibilidad condicionada por el perfil de la sesion.
- La grilla usa `#modulos-grid` y `modulo-card`: cada card mide `100px` en escritorio y `156px` hasta `1199.98px`, con altura uniforme y estilos acotados a esta pantalla.
- El sector derecho usa CSS Grid con filas `auto minmax(40px, auto)` y `row-gap: 4px`: titulo arriba y espacio reservado para alertas abajo, incluso cuando esta vacio.
- Perfiles, navegacion y alertas conservan su logica PHP, orden, colores, textos y cantidades dinamicas.

## Recomendaciones para seguir mejorando la documentacion

- Agregar un dump base anonimizando datos sensibles o documentar de donde obtenerlo.
- Documentar credenciales de acceso local no sensibles o el proceso para crear un usuario inicial.
- Separar documentacion tecnica de archivos operativos y respaldos locales.
- Incorporar una guia corta de deploy y una checklist de validacion manual por modulo.
