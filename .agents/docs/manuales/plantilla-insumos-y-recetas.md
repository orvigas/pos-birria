# Plantilla de Carga Inicial — Insumos y Recetas (`Admin → Inventario` y `Admin → Recetas`)

Esta guía está alineada con los **30 productos activos en producción** (`24` simples, `4` combos y `2` especiales de sistema) para que el módulo de **Inventario (Outbox)** y el **Estado de Resultados (P&L)** calculen tu costo teórico y utilidad real con precisión.

> [!TIP]
> **Orden recomendado de captura en `https://pos.birriaelmuneco.com`:**
> 1. **Primero:** Da de alta tus **Insumos** y registra su primera **Entrada por Compra** en **Admin → Inventario** (el sistema convierte automáticamente `kg → g` y `L → ml` y calcula el costo promedio ponderado).
> 2. **Segundo:** Captura las **Recetas** de los **24 platillos simples** en **Admin → Recetas** (los **4 combos** no llevan receta propia: al cobrarse, el sistema explota automáticamente las recetas de los productos simples que los componen).
> 3. **Tercero:** Agrega **Empaques por canal** (`PARA_LLEVAR` y `WHATSAPP`) y el delta de **Extra de queso** en molotes.

---

## 1. Catálogo Sugerido de Insumos (`Admin → Inventario`)

Llena primero tus costos reales de compra en esta tabla y regístralos en el POS:

| Categoría sugerida | Insumo | Unidad base (SI) | Presentación de compra | Stock mínimo sugerido | Tu costo de compra (`$ MXN`) |
| :--- | :--- | :---: | :---: | :---: | :---: |
| **Cárnicos** | Carne de birria cocida / deshebrada | `g` | `1 kg` (`1000 g`) | `5000 g` | `$ ________` |
| **Cárnicos** | Consomé preparado (caldo) | `ml` | `1 L` (`1000 ml`) | `5000 ml` | `$ ________` |
| **Cárnicos** | Tinga de pollo | `g` | `1 kg` (`1000 g`) | `2000 g` | `$ ________` |
| **Cárnicos** | Chicharrón prensado | `g` | `1 kg` (`1000 g`) | `2000 g` | `$ ________` |
| **Cárnicos** | Picadillo preparado | `g` | `1 kg` (`1000 g`) | `2000 g` | `$ ________` |
| **Cárnicos** | Chorizo con papa (guiso) | `g` | `1 kg` (`1000 g`) | `2000 g` | `$ ________` |
| **Lácteos** | Queso Oaxaca / quesillo | `g` | `1 kg` (`1000 g`) | `3000 g` | `$ ________` |
| **Lácteos** | Requesón | `g` | `1 kg` (`1000 g`) | `1500 g` | `$ ________` |
| **Verduras / Guisos** | Champiñones guisados | `g` | `1 kg` (`1000 g`) | `1000 g` | `$ ________` |
| **Verduras / Guisos** | Rajas con queso (guiso) | `g` | `1 kg` (`1000 g`) | `1000 g` | `$ ________` |
| **Verduras / Guisos** | Setas guisadas | `g` | `1 kg` (`1000 g`) | `1000 g` | `$ ________` |
| **Verduras / Guisos** | Huitlacoche guisado | `g` | `1 kg` (`1000 g`) | `1000 g` | `$ ________` |
| **Abarrotes** | Masa de maíz (para molotes) | `g` | `1 kg` (`1000 g`) | `5000 g` | `$ ________` |
| **Abarrotes** | Tortilla de maíz | `pza` | `1 kg` (aprox. `30 pzas`) | `100 pza` | `$ ________` |
| **Abarrotes** | Fideos / pasta ramen | `pza` | `Paquete / Caja` | `15 pza` | `$ ________` |
| **Abarrotes** | Cebolla y cilantro picado | `g` | `1 kg` (`1000 g`) | `1000 g` | `$ ________` |
| **Abarrotes** | Salsa / limón (guarnición) | `ml` | `1 L` (`1000 ml`) | `2000 ml` | `$ ________` |
| **Abarrotes** | Aceite para freír | `ml` | `1 L` (`1000 ml`) | `3000 ml` | `$ ________` |
| **Bebidas** | Refresco (unidad) | `pza` | `Caja / Reja` | `24 pza` | `$ ________` |
| **Bebidas** | Agua Natural 1/2 L (botella) | `pza` | `Paquete` | `24 pza` | `$ ________` |
| **Bebidas** | Agua Fresca preparada | `ml` | `1 L` (`1000 ml`) | `5000 ml` | `$ ________` |
| **Bebidas** | Café de olla preparado | `ml` | `1 L` (`1000 ml`) | `2000 ml` | `$ ________` |
| **Empaques** | Vaso térmico 8 oz + tapa (consomé) | `pza` | `Paquete` | `50 pza` | `$ ________` |
| **Empaques** | Vaso 1/2 L + tapa / popote | `pza` | `Paquete` | `50 pza` | `$ ________` |
| **Empaques** | Envase / bolsa 1 L (agua / birria) | `pza` | `Paquete` | `30 pza` | `$ ________` |
| **Empaques** | Contenedor térmico / plato para llevar | `pza` | `Paquete` | `50 pza` | `$ ________` |
| **Empaques** | Bolsa de papel / camiseta | `pza` | `Paquete` | `100 pza` | `$ ________` |

---

## 2. Recetas Base por Producto Simple (`Admin → Recetas`)

### A. Birria, Tacos, Quesabirrias y Consomé (`8` productos)
*(Nota: **Orden de 3 Quesabirrias** incluye el consomé de cortesía de 8 oz / `240 ml` dentro de su receta base.)*

| ID BD | Platillo | Precio venta | Ingredientes y porciones base a capturar | Empaque `PARA_LLEVAR` / `WHATSAPP` |
| :---: | :--- | :---: | :--- | :--- |
| `2` | **Taco de Birria** | `$30.00` | `___ g` carne birria · `2 pza` tortilla · `___ g` cebolla/cilantro · `___ ml` salsa | Contenedor / papel + bolsa |
| `3` | **Quesabirria** | `$45.00` | `___ g` carne birria · `___ g` queso · `2 pza` tortilla · `___ ml` salsa | Contenedor térmico + bolsa |
| `4` | **Orden de 3 Quesabirrias** | `$135.00` | `___ g` carne birria (×3) · `___ g` queso (×3) · `6 pza` tortilla · **`240 ml` consomé cortesía** | Contenedor + vaso 8 oz + tapa + bolsa |
| `28` | **Birria Grande** | `$115.00` | `___ g` carne birria · `___ ml` consomé · `___ pza` tortillas · `___ g` cebolla/cilantro | Envase 1 L + bolsa |
| `29` | **Birria Chica** | `$75.00` | `___ g` carne birria · `___ ml` consomé · `___ pza` tortillas · `___ g` cebolla/cilantro | Envase 1/2 L + bolsa |
| `30` | **Birriamen** | `$120.00` | `1 pza` ramen · `___ g` carne birria · `___ ml` consomé · `___ g` cebolla/cilantro | Contenedor sopero + tapa + bolsa |
| `31` | **Consomé (sin carne)** | `$45.00` | `___ ml` consomé · `___ g` cebolla/cilantro | Vaso térmico + tapa + bolsa |

### B. Molotes (`11` productos)
*(Modificador **`Extra de queso` (`+$5.00`)**: configurar delta de **`+ ___ g` de queso** solo en molotes sueltos.)*

| ID BD | Platillo | Precio venta | Ingredientes y porciones base a capturar | Empaque `PARA_LLEVAR` / `WHATSAPP` |
| :---: | :--- | :---: | :--- | :--- |
| `10` | **Molote de Tinga de Pollo** | `$30.00` | `___ g` masa · `___ g` tinga · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `11` | **Molote de Papas con Chorizo** | `$30.00` | `___ g` masa · `___ g` papa/chorizo · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `12` | **Molote de Queso** | `$30.00` | `___ g` masa · `___ g` queso · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `13` | **Molote de Champiñones** | `$30.00` | `___ g` masa · `___ g` champiñones · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `14` | **Molote de Rajas con Queso** | `$30.00` | `___ g` masa · `___ g` rajas/queso · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `15` | **Molote de Requesón** | `$30.00` | `___ g` masa · `___ g` requesón · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `16` | **Molote de Chicharrón Prensado** | `$32.00` | `___ g` masa · `___ g` chicharrón · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `17` | **Molote de Birria** | `$30.00` | `___ g` masa · `___ g` carne birria · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `18` | **Molote Combinado** | `$35.00` | `___ g` masa · `___ g` guiso/queso · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `32` | **Molote de Picadillo** | `$30.00` | `___ g` masa · `___ g` picadillo · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `33` | **Molote de Setas** | `$30.00` | `___ g` masa · `___ g` setas · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |
| `34` | **Molote de Huitlacoche** | `$30.00` | `___ g` masa · `___ g` huitlacoche · `___ ml` aceite · `___ ml` salsa | Contenedor / bolsa papel |

### C. Bebidas (`5` productos)

| ID BD | Bebida | Precio venta | Porción base a capturar | Empaque `PARA_LLEVAR` / `WHATSAPP` |
| :---: | :--- | :---: | :--- | :--- |
| `19` | **Agua Fresca 1/2 Litro** | `$25.00` | `500 ml` agua fresca | Vaso 1/2 L + tapa |
| `20` | **Agua Fresca 1 Litro** | `$45.00` | `1000 ml` agua fresca | Envase 1 L |
| `21` | **Refresco** | `$30.00` | `1 pza` refresco | — (opcional bolsa) |
| `22` | **Café de Olla** | `$25.00` | `___ ml` café de olla | Vaso térmico + tapa |
| `35` | **Agua Natural 1/2 Litro** | `$15.00` | `1 pza` agua natural 1/2 L | — |

---

## 3. Referencia de Combos (Descuento Automático — No requieren receta propia)

| ID BD | Combo | Precio venta | Qué descuenta automáticamente al cobrarse |
| :---: | :--- | :---: | :--- |
| `23` | **Festín Familiar: 6 Quesabirrias, 2 Consomés y 2 L de Agua** | `$329.00` | 2× `Orden de 3 Quesabirrias` + 2× `Consomé (sin carne)` + 2× `Agua Fresca 1 Litro` |
| `24` | **Dúo Birriero: 2 Órdenes de Quesabirrias + 1 Taco** | `$285.00` | 2× `Orden de 3 Quesabirrias` + 1× `Taco de Birria` |
| `25` | **Antojo Entre Semana: 2 Molotes + Bebida** | `$80.00` | Los 2 molotes simples elegidos + la bebida elegida |
| `26` | **Tripleta Molotera: 3 Molotes a tu Gusto** | `$85.00` | Los 3 molotes simples elegidos |
