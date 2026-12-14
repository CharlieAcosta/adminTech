-- ETAPA 3 (Panel de analitica): fecha de finalizacion opcional de la obra vinculada al Seguimiento.
-- Ultimo dia efectivo de ejecucion del Seguimiento; acota el calculo de jornales utilizados.
-- NULL = sin fecha informada (el calculo llega hasta la fecha actual). Los registros existentes quedan en NULL.
-- Migracion aditiva e idempotente (MySQL 5.7): solo agrega la columna si no existe; no modifica ni elimina datos.
-- Sin procedimientos almacenados ni cambios de delimitador: el panel de migraciones ejecuta el archivo con multi_query.

SET @admintech_sql_fecha_finalizacion = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE seguimiento_obras ADD COLUMN fecha_finalizacion DATE NULL DEFAULT NULL AFTER id_obra',
        'SELECT 1'
    )
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'seguimiento_obras'
      AND column_name = 'fecha_finalizacion'
);

PREPARE admintech_stmt_fecha_finalizacion FROM @admintech_sql_fecha_finalizacion;
EXECUTE admintech_stmt_fecha_finalizacion;
DEALLOCATE PREPARE admintech_stmt_fecha_finalizacion;
