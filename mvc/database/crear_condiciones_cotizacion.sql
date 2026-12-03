-- CL-012.7.2a — importar en base de pruebas respaldada.
-- No cambia precios, cotizaciones ni OT preexistentes.
CREATE TABLE IF NOT EXISTS catalogo_localidades_cobro (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 localidad VARCHAR(140) NOT NULL,
 comuna VARCHAR(120) NOT NULL,
 km_sugeridos DECIMAL(10,2) UNSIGNED NOT NULL,
 activo TINYINT(1) NOT NULL DEFAULT 1,
 actualizado_el TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_localidad_comuna(localidad,comuna)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cotizacion_condiciones_pactadas (
 cotizacion_id BIGINT UNSIGNED PRIMARY KEY,
 oferta_hasta DATE NOT NULL,
 ejecucion_desde DATE NULL,
 ejecucion_hasta DATE NULL,
 politica ENUM('fija','reconfirmar') NOT NULL,
 localidad_id BIGINT UNSIGNED NULL,
 localidad VARCHAR(140) NULL,
 comuna VARCHAR(120) NULL,
 km_cobrables DECIMAL(10,2) UNSIGNED NULL,
 tarifa_km DECIMAL(12,4) UNSIGNED NULL,
 moneda ENUM('CLP','UF') NOT NULL,
 movilidad_nota VARCHAR(500) NULL,
 aceptado_por BIGINT UNSIGNED NULL,
 aceptado_el DATETIME NULL,
 evidencia_aceptacion VARCHAR(500) NULL,
 FOREIGN KEY (cotizacion_id) REFERENCES cotizaciones(id),
 FOREIGN KEY (localidad_id) REFERENCES catalogo_localidades_cobro(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
