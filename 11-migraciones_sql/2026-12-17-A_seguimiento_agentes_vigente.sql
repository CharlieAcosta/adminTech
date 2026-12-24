-- PANEL DE ANALITICA v2.0 (modelo hibrido): vigencia de las asignaciones manuales de agentes a un Seguimiento.
-- vigente = 1 -> asignacion manual activa (el Seguimiento funciona en modo manual si tiene al menos una).
-- vigente = 0 -> relacion historica inactiva: se conserva, no cuenta como asignacion y puede reactivarse.
-- Las relaciones existentes (anteriores a v1.8) quedan INACTIVAS: la columna se agrega con DEFAULT 0 y no se activa ninguna.
-- Migracion aditiva e idempotente (MySQL 5.7): solo agrega la columna si no existe; no modifica ni elimina datos ni otras tablas.
-- Sin procedimientos almacenados ni cambios de delimitador: el panel de migraciones ejecuta el archivo con multi_query.

SET @admintech_sql_vigente = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE seguimiento_agentes ADD COLUMN vigente TINYINT(1) NOT NULL DEFAULT 0 AFTER id_usuario_alta',
        'SELECT 1'
    )
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'seguimiento_agentes'
      AND column_name = 'vigente'
);

PREPARE admintech_stmt_vigente FROM @admintech_sql_vigente;
EXECUTE admintech_stmt_vigente;
DEALLOCATE PREPARE admintech_stmt_vigente;
