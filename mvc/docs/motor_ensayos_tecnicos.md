# CL-003 — Motor de formularios técnicos (primera iteración)
Estado: prototipo de código; no validado normativamente ni desplegado.

- Definiciones inmutables en TechnicalForm.php; ID versionado, código de ensayo, versión del esquema y algoritmo, campos tipados, unidades, tablas repetibles, límites de captura. No editor de fórmulas arbitrarias.
- El navegador renderiza la definición de la API. El servidor valida y calcula; no confía en resultados enviados por el navegador.
- Único método de demostración: S02-piloto-v1, humedad a partir de masas; múltiples lecturas independientes, sin promedio ni decisión de conformidad. Norma pendiente, límites de captura no normativos. No sustituye captura S02 anterior.
- /demo/ensayos-tecnicos.html, accesible a administrador autenticado de pruebas, sin OT. GET /api/ensayos-tecnicos/definiciones, POST calcular y guardar. CSRF en POST. Permisos de laboratorista y alcance de datos pendientes.
- Guardado real de borrador en lab_ejecuciones/lab_resultados, versión payload 2 cifrada por fila/contexto existente. No modifica el flujo OT ni informes legados. No guarda si la configuración privada technical_forms_test_write no es estrictamente true; activar únicamente en una copia de pruebas, con respaldo, tras aplicar crear_envios_formularios_tecnicos.sql y verificar InnoDB. No activar en producción. Usar ID de muestra ficticia existente.
- lab_form_envios proporciona idempotencia por actor/UUID; mismo contenido retorna resultado existente, contenido distinto devuelve conflicto. El UUID dura durante la página; no se ofrece offline ni reintento persistente tras recarga. Verificar historial antes de iniciar un registro tras error incierto.
- No se implementa corrección, aprobación, equipo, calibración, catálogo normativo completo, registro de puntos sin OT ni emisión oficial. Metadatos del ejecutor distintos del usuario registrador se definirán con método validado.
- Pruebas: php mvc/backend/tests/TechnicalFormTest.php; php mvc/backend/tests/LaboratorioTest.php; node --check mvc/frontend/ensayos-tecnicos.js.
- Pruebas manuales pendientes: sesión/permisos/CSRF, cálculo de dos lecturas, filas inválidas, guardado bloqueado por defecto, habilitar solo copia aislada, persistencia cifrada y lectura desde historial legado, UUID repetido y diferente contenido, rollback y compatibilidad con OT.
- CL-004: granulometría completa después de identificar método/edición, unidades, tolerancias y casos de referencia. No declarar cumplimiento INN.
