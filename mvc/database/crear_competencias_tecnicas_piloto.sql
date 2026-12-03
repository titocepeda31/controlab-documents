-- CL-011.4: solo base de pruebas aislada y respaldada.
-- No concede permisos automaticamente ni modifica perfiles existentes.
CREATE TABLE IF NOT EXISTS lab_competencias_piloto (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 codigo VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 accion ENUM('otorgada','revocada') NOT NULL,
 rol_objetivo ENUM('administrador','laboratorista') NOT NULL,
 vigente_hasta DATE NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 datos LONGTEXT NULL,
 creado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 KEY ix_competencia_usuario (usuario_id,codigo,id),
 CHECK (usuario_id<>actor_id),
 CHECK ((accion='otorgada' AND vigente_hasta IS NOT NULL) OR (accion='revocada' AND vigente_hasta IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
