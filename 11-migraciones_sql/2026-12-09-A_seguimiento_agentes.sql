CREATE TABLE IF NOT EXISTS seguimiento_agentes (
    id_seguimiento_agente INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_previsita INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NOT NULL,
    id_usuario_alta INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_seguimiento_agente),
    UNIQUE KEY uq_seg_agentes_previsita_usuario (id_previsita, id_usuario),
    KEY idx_seg_agentes_usuario (id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
