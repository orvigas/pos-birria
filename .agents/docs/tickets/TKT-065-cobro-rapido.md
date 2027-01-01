# TKT-065: Cobrar sin buscar el botón ni teclear el efectivo

- **Fase:** 1 (Core POS) · **Tipo:** mejora · **Estado:** Documentado
- **Origen:** [auditoría UX](../planes/2026-12-31-auditoria-ux.md) §1 y §2.1; alcance aprobado por el usuario.

## Criterios de aceptación
- [x] A 390×844 y 1024×768, «Cobrar» se ve sin deslizar, con la comanda vacía o con 15 líneas.
- [x] Bajo 1024 px: barra fija con artículos, total y «Cobrar»; tocar el total abre la comanda.
- [x] Desde 1024 px: la comanda queda fija; solo se desplaza su lista.
- [x] Efectivo: «Exacto», $100, $200 y $500 llenan «Recibido» (no cobran); se ocultan los que no alcanzan.
- [x] Métodos de pago como botones; «Monto aplicado» solo en pago mixto.
- [x] El cambio se ve en grande al capturar y después de cobrar, en Catálogo y Órdenes.
- [x] Un pago sin efectivo nunca envía un «recibido» distinto del monto.
- [x] Canal con mesa sin mesa elegida: «Cobrar» abre la comanda.
- [x] «Ayuda» no tapa «Cobrar»; los cuadros de cobro se pueden desplazar.
- [x] Se conservan «Cobrando…», la protección de doble envío, el PIN y el borrador.

## Diseño técnico
Solo `frontend/`, sin cambios de API ni de stores. Componentes nuevos `CobroEfectivo.vue`, `MetodosPago.vue` y `AvisoCambio.vue`; cambios en `CatalogoView.vue`, `OrdenesView.vue` y la posición de «Ayuda» en `App.vue`.

## Fuera de alcance
«Enviar a cocina», agrupar productos repetidos, agregar sin modal, cabecera compacta y pantalla de venta terminada.

## QA (aprobado)
- Suite completa en verde, cobertura sobre 95 %, typecheck limpio.
- Chromium con API simulada a 390×844, 360×640, 768×1024, 1024×768 y 1280×800: 36 chequeos, incluido «Cobrar» visible sin deslizar con 0 y 15 líneas.
- Se corrigió en QA una capa (`z-10` de `main`) que dejaba «Ayuda» sobre la comanda.
- Cambiaron pruebas previas de pago: en pago único ya no existe «Monto aplicado».
- El cobro desde Órdenes se probó con pruebas de componente, no en navegador. Sin dispositivos reales ni backend real.

Pendiente del release: capturas (`03`, `03b`), PDF de manuales, envío por correo y avisar a los cajeros.
