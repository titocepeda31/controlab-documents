-- CL-012.6: solo base de pruebas aislada y respaldada.
-- Correlativos piloto separados de los oficiales y del constructor legado.
CREATE TABLE IF NOT EXISTS lab_informes_piloto (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 obra_id BIGINT UNSIGNED NOT NULL,
 ot_id BIGINT UNSIGNED NOT NULL,
 correlativo BIGINT UNSIGNED NOT NULL,
 autor_id BIGINT UNSIGNED NOT NULL,
 creado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_piloto_obra_numero(obra_id,correlativo),
 KEY ix_piloto_ot(ot_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lab_informes_versiones_piloto (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 informe_id BIGINT UNSIGNED NOT NULL,
 version INT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 client_uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 solicitud_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 datos_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 pdf_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 datos LONGTEXT NULL,
 pdf LONGBLOB NULL,
 creado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_piloto_version(informe_id,version),
 UNIQUE KEY uq_piloto_envio(actor_id,client_uuid),
 FOREIGN KEY (informe_id) REFERENCES lab_informes_piloto(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lab_informes_revision_piloto (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 version_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 datos LONGTEXT NULL,
 creado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_piloto_revision_version(version_id),
 FOREIGN KEY (version_id) REFERENCES lab_informes_versiones_piloto(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
