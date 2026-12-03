-- CL-010: únicamente en copia de pruebas aislada y respaldada.
-- Incluye S35 para instalaciones que aún no aplicaron agregar_absorcion_terreno.sql.
-- No altera tablas ni sustituye códigos existentes; revisar coincidencia de nombre/familia.
INSERT IGNORE INTO lab_ensayos_catalogo(codigo,nombre,familia,captura_piloto) VALUES
('S35','Absorción de terreno (sanitaria)','Terreno',1),
('S36','Penetrómetro instrumental (procedimiento por confirmar)','Terreno',1),
('S37','Espesor de carpetas','Terreno',1),
('S38','Condición de filtro','Terreno',1);
