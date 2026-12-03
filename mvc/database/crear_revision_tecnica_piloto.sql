-- CL-011: solo copia de pruebas aislada y respaldada.
-- Aprobacion de flujo piloto, nunca autorizacion oficial.
CREATE TABLE IF NOT EXISTS lab_revision_piloto (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 resultado_id BIGINT UNSIGNED NULL,
 exploracion_id BIGINT UNSIGNED NULL,
 accion ENUM('solicitado','devuelto','aprobado_piloto','corregido','nueva_version') NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 contenido_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 datos LONGTEXT NULL,
 creado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 KEY ix_revision_resultado (resultado_id,id),
 KEY ix_revision_exploracion (exploracion_id,id),
 FOREIGN KEY (resultado_id) REFERENCES lab_resultados(id),
 FOREIGN KEY (exploracion_id) REFERENCES lab_exploraciones(id),
 CHECK ((resultado_id IS NULL) <> (exploracion_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lab_referencia_piloto (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 material_id BIGINT UNSIGNED NOT NULL,
 metodo ENUM('proctor','relativa') NOT NULL,
 resultado_1 BIGINT UNSIGNED NOT NULL,
 resultado_2 BIGINT UNSIGNED NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 datos LONGTEXT NULL,
 creado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (material_id) REFERENCES lab_materiales(id),
 FOREIGN KEY (resultado_1) REFERENCES lab_resultados(id),
 FOREIGN KEY (resultado_2) REFERENCES lab_resultados(id),
 CHECK ((metodo='proctor' AND resultado_2 IS NULL) OR (metodo='relativa' AND resultado_2 IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
