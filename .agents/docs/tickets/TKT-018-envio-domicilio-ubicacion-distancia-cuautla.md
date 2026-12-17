# TKT-018: Domicilio con Ubicación GPS/Dirección, Distancia Vial y Tarifas en Cuautla

- **Estado:** `Documentado`
- **Fase:** Fase 1.5 (Logística y Tarifas Open Source)
- **Rama:** `feat/TKT-016-impresion-58mm-bot-rapido-y-envios`

## Objetivo
Al elegir entrega a domicilio en WhatsApp, solicitar ubicación GPS nativa (`location_request_message`) o dirección escrita, calcular distancia vial desde el negocio (`18.818236, -98.969145`, Cuautla, Morelos) usando APIs gratuitas sin tarjeta (**OpenRouteService** + fallback **Photon/Nominatim** + **Haversine × 1.30**), validar rango máximo de **8 km**, aplicar tarifa escalonada cada 2 km (**\$20 / \$35 / \$50 / \$70 MXN**) mediante ítem `SYS-DELIVERY` (`TipoProducto::Especial`, también visible en POS) y guardar enlace de Google Maps en `orden.notas`.

## Criterios de Aceptación
- [x] `config/delivery.php` + `.env` / `compose.prod.yaml` con origen, tope 8 km, tramos configurables y `DELIVERY_ORS_API_KEY` opcional.
- [x] `MetaCloudApiClient::sendLocationRequest` + soporte de mensajes `type === 'location'` en `WhatsAppWebhookController` y `ProcesarMensajeWhatsAppJob`.
- [x] `DeliveryQuoteService` con caché Redis, ORS Directions V2 / Pelias, fallbacks Photon → Nominatim y Haversine × 1.30.
- [x] Producto de sistema `SYS-DELIVERY` (`TipoProducto::Especial`) sembrado en `CatalogoBaseSeeder` (visible en POS) y agregado automáticamente al confirmar pedido a domicilio.
- [x] Suite TDD PHPUnit en verde cubriendo GPS, texto geocodificado, fuera de rango `> 8 km`, fallback Haversine y `SYS-DELIVERY`.
