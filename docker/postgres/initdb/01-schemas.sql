-- Esquemas modulares de Fase 1 (pos-birria, 5FN)
-- Regla de independencia: Fase 1 solo crea seguridad, catalogo, pos y auditoria.
-- Los esquemas de Fase 2 (inventario, recetas) y Fase 3 (finanzas) se crearán
-- únicamente cuando sus módulos sean incorporados.

CREATE SCHEMA IF NOT EXISTS seguridad;
CREATE SCHEMA IF NOT EXISTS catalogo;
CREATE SCHEMA IF NOT EXISTS pos;
CREATE SCHEMA IF NOT EXISTS auditoria;
CREATE SCHEMA IF NOT EXISTS configuracion;
