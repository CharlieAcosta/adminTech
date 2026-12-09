CREATE TABLE IF NOT EXISTS seguimiento_obras (
    id_seguimiento_obra INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_previsita INT UNSIGNED NOT NULL,
    id_obra INT NOT NULL,
    id_usuario_alta INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_seguimiento_obra),
    UNIQUE KEY uq_seg_obras_previsita (id_previsita),
    KEY idx_seg_obras_obra (id_obra)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
