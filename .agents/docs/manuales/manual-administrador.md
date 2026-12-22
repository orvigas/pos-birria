# Manual de Usuario — Administrador (`administrador`)

> **Versión:** `v1.1.0` · **Acceso POS:** `https://pos.birriaelmuneco.com` · Incluye **todo lo de los manuales de [Cajero](./manual-cajero.md) y [Gerente](./manual-gerente.md)** más la administración de usuarios, configuración global y operación del servidor.

---

## 1. Gestión de Usuarios, Roles y PIN (`Admin → Usuarios y PIN`)
1. **Alta de usuario:** captura nombre, correo electrónico, contraseña inicial, rol (`cajero`, `gerente` o `administrador`) y estado activo/inactivo.
2. **Asignación y rotación de PIN:** asigna un PIN numérico a gerentes y administradores para autorizar cancelaciones y movimientos de caja. El PIN siempre se guarda hasheado y nunca es visible en texto plano.
3. **Principio de menor privilegio:** otorga `cajero` al personal de ventanilla, `gerente` a encargados de turno/inventario y reserva `administrador` para la dirección del negocio.
4. **Cambio de rol o permisos:** tras modificar roles, indica al usuario cerrar sesión e iniciar nuevamente para refrescar sus permisos en el POS.

---

## 2. Configuración Dinámica del Negocio (`Admin → ⚙️ Configuración`)
Los bloques se renderizan dinámicamente desde `configuracion.secciones` y `configuracion.parametros` (cacheados en Redis y servidos sin reiniciar contenedores):

### Datos del Negocio
- Nombre comercial, teléfono/WhatsApp público, dirección física.
- **Latitud y Longitud** del local: usadas por el servicio de envíos para calcular distancias desde la sucursal hasta el cliente.

### Bot WhatsApp y Envíos a Domicilio
- **Toggle `Ofrecer envíos a domicilio` (`bot.envios_activos`):** apágalo en cualquier momento si no hay repartidores disponibles; el bot ofrecerá únicamente recolección en sucursal.
- **Tarifas por tramo (Cuautla, Morelos):** rango máximo 8 km en tramos de 2 km (`\$20 / \$35 / \$50 / \$70 MXN`).

### Cuenta para Depósito / Transferencia y Comprobantes
- **Banco**, **Titular** y **CLABE (18 dígitos) / Tarjeta:** el bot de WhatsApp lee estos valores directamente para solicitar prepago obligatorio antes de preparar el pedido.
- **Rotación de comprobantes (`pagos.retencion_comprobantes_dias`):** valor predeterminado **`60` días (bimestral)**, editable a **`30` días (mensual)** o lo que requiera tu contabilidad. La tarea programada `pos:purgar-comprobantes` elimina comprobantes vencidos del volumen privado `pos-private`.

---

## 3. Operación y Mantenimiento de Producción
- **Landing Pública:** `https://birriaelmuneco.com` (refleja menús, precios, fotos default y datos del negocio en tiempo real).
- **Terminal POS:** `https://pos.birriaelmuneco.com` (`noindex, nofollow`).
- **Bot WhatsApp:** `+52 1 735 278 2306` (webhook Meta Cloud API).
- **Despliegue, Respaldos y Rollback:** consulta el procedimiento completo en [despliegue-produccion.md](../devops/despliegue-produccion.md).
  - Respaldos automáticos diarios (`03:00 America/Mexico_City`, cifrados con `age` hacia Cloudflare R2).
  - Cualquier release a producción requiere autorización explícita antes de integrar `develop → main`.

---

## 4. Auditoría y Buenas Prácticas de Seguridad
- Revisa periódicamente los usuarios activos y desactiva cuentas de excolaboradores de inmediato.
- Nunca guardes credenciales en el repositorio; las credenciales maestras locales residen únicamente en `CREDENCIALES-PRODUCCION.txt` (ignorado por Git).
- Verifica periódicamente que la **CLABE** y el **titular** en `Admin → ⚙️ Configuración` estén vigentes antes de abrir turno.
