-- CL-010 iteración 2: ejecutar en copia de pruebas aislada y respaldada.
-- No reemplaza S24 (absorción de áridos). No sobrescribe código existente.
INSERT IGNORE INTO lab_ensayos_catalogo(codigo,nombre,familia,captura_piloto)
VALUES ('S35','Absorción de terreno (sanitaria)','Terreno',1);
