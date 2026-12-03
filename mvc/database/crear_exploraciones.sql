-- CL-010. Ejecutar únicamente en copia aislada de pruebas respaldada.
-- Requiere núcleo de laboratorio y OT existentes; no altera tablas previas.
CREATE TABLE IF NOT EXISTS lab_exploraciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 ot_id BIGINT UNSIGNED NOT NULL,
 obra_id BIGINT UNSIGNED NOT NULL,
 codigo VARCHAR(80) NOT NULL,
 fecha DATE NOT NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 estado ENUM('borrador','aprobado','reemplazado','anulado') NOT NULL DEFAULT 'borrador',
 actor_id BIGINT UNSIGNED NOT NULL,
 client_uuid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 datos LONGTEXT NULL,
 creado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_exploracion_ot_codigo (ot_id,codigo),
 UNIQUE KEY uq_exploracion_envio (actor_id,client_uuid),
 FOREIGN KEY (ot_id) REFERENCES ot_ordenes(id),
 FOREIGN KEY (obra_id) REFERENCES obras(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lab_exploracion_muestras (
 exploracion_id BIGINT UNSIGNED NOT NULL,
 muestra_id BIGINT UNSIGNED NOT NULL,
 estrato_codigo VARCHAR(80) NOT NULL,
 PRIMARY KEY (exploracion_id,muestra_id),
 UNIQUE KEY uq_exploracion_muestra_origen (muestra_id),
 FOREIGN KEY (exploracion_id) REFERENCES lab_exploraciones(id),
 FOREIGN KEY (muestra_id) REFERENCES lab_muestras(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
