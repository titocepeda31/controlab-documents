-- CL-011.5: exclusivamente en copia de pruebas aislada y respaldada.
-- Registra revocaciones irreversibles en piloto; no borra ni recalcula resultados.
CREATE TABLE IF NOT EXISTS lab_revocaciones_referencia_piloto (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 referencia_id BIGINT UNSIGNED NULL,
 externa_id BIGINT UNSIGNED NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 datos LONGTEXT NULL,
 creado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_revocacion_interna(referencia_id),
 UNIQUE KEY uq_revocacion_externa(externa_id),
 FOREIGN KEY (referencia_id) REFERENCES lab_referencia_piloto(id),
 FOREIGN KEY (externa_id) REFERENCES lab_referencias_externas_piloto(id),
 CHECK ((referencia_id IS NULL) <> (externa_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
