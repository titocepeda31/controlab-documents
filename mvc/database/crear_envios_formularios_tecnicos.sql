-- CL-003: SOLO base de pruebas aislada, con respaldo y autorización.
-- No ejecutar todavía en producción. No modifica tablas previas.
CREATE TABLE IF NOT EXISTS lab_form_envios (
 actor_id BIGINT UNSIGNED NOT NULL,
 client_uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 resultado_id BIGINT UNSIGNED NULL,
 creado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(actor_id,client_uuid),
 UNIQUE KEY uq_lab_form_resultado(resultado_id),
 CONSTRAINT fk_lab_form_resultado FOREIGN KEY(resultado_id) REFERENCES lab_resultados(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
