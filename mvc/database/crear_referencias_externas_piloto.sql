-- CL-011.3: exclusivamente en copia de pruebas aislada y respaldada.
-- No modifica referencias existentes ni autoriza emision oficial.
CREATE TABLE IF NOT EXISTS lab_referencias_externas_piloto (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 material_id BIGINT UNSIGNED NOT NULL,
 metodo ENUM('proctor','relativa') NOT NULL,
 documento_clave CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 contenido_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 estado ENUM('pendiente','revisada','rechazada') NOT NULL DEFAULT 'pendiente',
 actor_id BIGINT UNSIGNED NOT NULL,
 revisor_id BIGINT UNSIGNED NULL,
 datos LONGTEXT NULL,
 revision_datos LONGTEXT NULL,
 creado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 revisado_el DATETIME NULL,
 UNIQUE KEY uq_externa_documento(material_id,documento_clave),
 KEY ix_externa_material(material_id,metodo,estado,id),
 FOREIGN KEY (material_id) REFERENCES lab_materiales(id),
 CHECK ((estado='pendiente' AND revisor_id IS NULL AND revisado_el IS NULL) OR
        (estado IN ('revisada','rechazada') AND revisor_id IS NOT NULL AND revisor_id<>actor_id AND revisado_el IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
