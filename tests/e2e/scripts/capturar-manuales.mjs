import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from '@playwright/test'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const REPO_ROOT = path.resolve(__dirname, '../../..')
const OUT_DIR = path.join(REPO_ROOT, '.agents/docs/manuales/imagenes')
const CREDS_FILE = path.join(REPO_ROOT, 'CREDENCIALES-PRODUCCION.txt')

const POS_URL = process.env.MANUAL_POS_URL || 'https://pos.birriaelmuneco.com'
const LANDING_URL = process.env.MANUAL_LANDING_URL || 'https://birriaelmuneco.com'
const WEBMAIL_URL = process.env.MANUAL_WEBMAIL_URL || 'https://webmail.birriaelmuneco.com'
const STALWART_URL = process.env.MANUAL_STALWART_URL || 'https://mail.birriaelmuneco.com/admin'

function readAdminCreds() {
  if (process.env.MANUAL_ADMIN_EMAIL && process.env.MANUAL_ADMIN_PASSWORD) {
    return {
      email: process.env.MANUAL_ADMIN_EMAIL,
      password: process.env.MANUAL_ADMIN_PASSWORD,
    }
  }
  const raw = fs.readFileSync(CREDS_FILE, 'utf8')
  const section = raw.split('[POS PWA — Usuarios de Producción]')[1] || ''
  const email = section.match(/Email:\s+(\S+)/)?.[1]
  const password = section.match(/Contraseña:\s+(\S+)/)?.[1]
  if (!email || !password) {
    throw new Error('No se pudieron leer credenciales de Orlando en CREDENCIALES-PRODUCCION.txt')
  }
  return { email, password }
}

// 1x1 PNG sample receipt mock (rendered as a clean styled receipt image via canvas data URL or SVG)
const MOCK_RECEIPT_SVG = Buffer.from(
  `<svg xmlns="http://www.w3.org/2000/svg" width="520" height="720" viewBox="0 0 520 720">
    <rect width="520" height="720" fill="#f8fafc"/>
    <rect x="24" y="24" width="472" height="672" rx="18" fill="#ffffff" stroke="#cbd5e1" stroke-width="2"/>
    <rect x="24" y="24" width="472" height="84" rx="18" fill="#0f766e"/>
    <text x="260" y="75" font-family="sans-serif" font-size="24" font-weight="bold" fill="#ffffff" text-anchor="middle">COMPROBANTE SPEI (EJEMPLO)</text>
    <text x="260" y="160" font-family="sans-serif" font-size="40" font-weight="bold" fill="#0f172a" text-anchor="middle">$265.00 MXN</text>
    <text x="260" y="195" font-family="sans-serif" font-size="16" fill="#059669" text-anchor="middle">Transferencia liquidada</text>
    <line x1="56" y1="225" x2="464" y2="225" stroke="#e2e8f0" stroke-width="2"/>
    <text x="56" y="270" font-family="sans-serif" font-size="16" fill="#64748b">Beneficiario</text>
    <text x="56" y="298" font-family="sans-serif" font-size="18" font-weight="bold" fill="#0f172a">Orlando Villegas Galan</text>
    <text x="56" y="346" font-family="sans-serif" font-size="16" fill="#64748b">Institución destino</text>
    <text x="56" y="374" font-family="sans-serif" font-size="18" font-weight="bold" fill="#0f172a">Mercado Pago W</text>
    <text x="56" y="422" font-family="sans-serif" font-size="16" fill="#64748b">CLABE destino</text>
    <text x="56" y="450" font-family="sans-serif" font-size="18" font-weight="bold" fill="#0f172a">•••• •••• •••• ••0068</text>
    <text x="56" y="498" font-family="sans-serif" font-size="16" fill="#64748b">Concepto</text>
    <text x="56" y="526" font-family="sans-serif" font-size="18" font-weight="bold" fill="#0f172a">Pedido WhatsApp ORD-EJEMPLO-01</text>
    <text x="56" y="574" font-family="sans-serif" font-size="16" fill="#64748b">Clave de rastreo</text>
    <text x="56" y="602" font-family="monospace" font-size="16" fill="#0f172a">SPEI20261221BIRRIA0009912</text>
  </svg>`,
  'utf8',
)

async function shot(page, filename) {
  const target = path.join(OUT_DIR, filename)
  await page.waitForTimeout(450)
  await page.screenshot({ path: target, type: 'png', fullPage: false })
  console.log(`CAPTURED: ${filename}`)
}

async function main() {
  fs.mkdirSync(OUT_DIR, { recursive: true })
  const creds = readAdminCreds()
  const browser = await chromium.launch({ headless: true })

  try {
    // 1. Public pages (Landing, Webmail, Stalwart)
    const pubCtx = await browser.newContext({ viewport: { width: 1280, height: 800 }, deviceScaleFactor: 2 })
    const pubPage = await pubCtx.newPage()

    await pubPage.goto(LANDING_URL, { waitUntil: 'networkidle' })
    await shot(pubPage, '15a-landing-hero.png')

    // Scroll to menus section and expand first menu if collapsed
    await pubPage.evaluate(() => {
      const el = document.querySelector('#menus') || document.querySelector('main')
      if (el) el.scrollIntoView({ behavior: 'instant', block: 'start' })
      else window.scrollTo(0, 780)
    })
    await pubPage.waitForTimeout(500)
    await shot(pubPage, '15b-landing-menu-carrito.png')

    await pubPage.goto(WEBMAIL_URL, { waitUntil: 'networkidle' })
    await shot(pubPage, '07-webmail-snappymail.png')

    await pubPage.goto(STALWART_URL, { waitUntil: 'networkidle' })
    await pubPage.waitForTimeout(1000)
    await shot(pubPage, '16-stalwart-admin.png')
    await pubCtx.close()

    // 2. POS PWA (Read-only live views)
    const posCtx = await browser.newContext({ viewport: { width: 1280, height: 800 }, deviceScaleFactor: 2 })
    const page = await posCtx.newPage()

    await page.goto(POS_URL, { waitUntil: 'networkidle' })
    await shot(page, '01-pos-login.png')

    // Login as administrator (read-only navigation)
    await page.locator('input[type="email"]').fill(creds.email)
    await page.locator('input[type="password"]').fill(creds.password)
    await page.getByRole('button', { name: /iniciar sesión|entrar/i }).click()
    await page.waitForSelector('[data-tour="nav-caja"]', { timeout: 15000 })
    await page.waitForLoadState('networkidle')

    // 02a: Caja (Abrir Turno)
    await page.locator('[data-tour="nav-caja"]').click()
    await page.waitForTimeout(600)
    await shot(page, '02a-pos-caja-abrir.png')

    // 03: Catálogo agrupado por menú
    await page.locator('[data-tour="nav-catalogo"]').click()
    await page.waitForTimeout(900)
    await shot(page, '03-pos-catalogo-menu.png')

    // 06: Asistente interactivo (? Ayuda)
    await page.getByRole('button', { name: /ayuda/i }).click()
    await page.waitForTimeout(500)
    await shot(page, '06-pos-asistente-ayuda.png')
    await page.getByRole('button', { name: /cerrar/i }).first().click()
    await page.waitForTimeout(300)

    // 04: Órdenes + panel impresora 58mm desplegado
    await page.locator('[data-tour="nav-ordenes"]').click()
    await page.waitForTimeout(700)
    const printerToggle = page.getByRole('button', { name: /58mm|80mm|impresora/i }).first()
    if (await printerToggle.isVisible()) {
      await printerToggle.click()
      await page.waitForTimeout(300)
    }
    await shot(page, '04-pos-ordenes-impresora.png')

    // Admin views
    await page.locator('[data-tour="nav-admin"]').click()
    await page.waitForTimeout(800)

    // 08: Admin Productos + Galería (clic en Fotos (N))
    const fotosBtn = page.getByRole('button', { name: /fotos/i }).first()
    if (await fotosBtn.isVisible()) {
      await fotosBtn.click()
      await page.waitForTimeout(600)
    }
    await shot(page, '08-admin-productos-galeria.png')

    // Cerrar modal de galería antes de cambiar de pestaña
    const cerrarGaleria = page.getByRole('button', { name: /cerrar/i }).first()
    if (await cerrarGaleria.isVisible()) {
      await cerrarGaleria.click()
      await page.waitForTimeout(300)
    } else {
      await page.keyboard.press('Escape')
      await page.waitForTimeout(300)
    }

    // 09: Inventario
    await page.getByRole('button', { name: /inventario/i }).first().click()
    await page.waitForTimeout(700)
    await shot(page, '09-admin-inventario.png')

    // 10: Recetas
    await page.getByRole('button', { name: /recetas/i }).first().click()
    await page.waitForTimeout(700)
    await shot(page, '10-admin-recetas.png')

    // 11: Finanzas
    await page.getByRole('button', { name: /finanzas/i }).first().click()
    await page.waitForTimeout(700)
    await shot(page, '11-admin-finanzas.png')

    // 12: Reportes P&L
    await page.getByRole('button', { name: /reportes/i }).first().click()
    await page.waitForTimeout(700)
    await shot(page, '12-admin-reportes-pl.png')

    // 13: Usuarios y PIN
    await page.getByRole('button', { name: /usuarios/i }).first().click()
    await page.waitForTimeout(700)
    await shot(page, '13-admin-usuarios-pin.png')

    // 14: Configuración (difuminando CLABE de 18 dígitos por privacidad)
    await page.getByRole('button', { name: /configuración/i }).first().click()
    await page.waitForTimeout(900)
    await page.evaluate(() => {
      for (const input of document.querySelectorAll('input')) {
        if (/^\d{16,18}$/.test(input.value.trim())) {
          input.style.filter = 'blur(5px)'
        }
      }
    })
    await shot(page, '14-admin-configuracion.png')

    // 3. Mocked read-only views (02b Caja cierre & 05 ComprobanteViewer) — ZERO prod mutations
    await page.route('**/api/v1/pos/turnos/actual', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            id: 999,
            terminal_id: 1,
            usuario_apertura_id: 3,
            horario_id: 1,
            estado: 'ABIERTO',
            fondo_inicial_mxn: '500.00',
            efectivo_esperado_mxn: '1845.00',
            abierto_en: new Date().toISOString(),
            movimientos: [
              { id: 1, tipo: 'ENTRADA', monto_mxn: '200.00', motivo: 'Cambio adicional', creado_en: new Date().toISOString() },
              { id: 2, tipo: 'RETIRO', monto_mxn: '120.00', motivo: 'Compra de limones', creado_en: new Date().toISOString() },
            ],
          },
        }),
      })
    })
    await page.route('**/api/v1/pos/ordenes/alertas', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            pendientes_whatsapp: 1,
            ultimo_comprobante_id: 42,
            ultimas: [
              {
                id: 501,
                folio: 'ORD-EJEMPLO-01',
                estado: 'PENDIENTE_PAGO',
                referencia_cliente: 'Cliente WhatsApp (Ejemplo)',
                total_mxn: '265.00',
              },
            ],
          },
        }),
      })
    })

    await page.locator('[data-tour="nav-caja"]').click()
    await page.waitForTimeout(800)
    await shot(page, '02b-pos-caja-cierre.png')

    // 13: Reparto tab (mocked order ready for delivery)
    await page.route('**/api/v1/pos/reparto/ordenes*', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: [
            {
              id: 502,
              folio: 'BM-REP-01',
              estado_operativo: 'lista',
              total_mxn: '265.00',
              creado_en: new Date().toISOString(),
              items: [
                { id: 1, nombre_snapshot: 'Orden de Quesabirrias', cantidad: 2, notas: 'Con cebolla y cilantro' },
              ],
              contacto_whatsapp: {
                wa_id: '5217351234567',
                nombre_perfil: 'Carlos Mendoza',
                tipo_entrega: 'DOMICILIO',
                direccion_entrega: 'Av. Reforma 142, Col. Centro, Cuautla',
                referencias_domicilio: 'Portón café frente a la farmacia',
                maps_url: 'https://maps.google.com/?q=18.812,-98.955',
                distancia_km: '2.40',
              },
              reparto: {
                sugerido_repartidor_id: null,
                eta_min_minutos: 14,
                eta_max_minutos: 20,
              },
            },
          ],
          mi_estado: { estado: 'DISPONIBLE', activas: 0 },
        }),
      })
    })
    const navReparto = page.locator('[data-tour="nav-reparto"], button:has-text("Reparto")').first()
    if (await navReparto.isVisible()) {
      await navReparto.click()
      await page.waitForTimeout(800)
      await shot(page, '13-pos-reparto.png')
    }

    // 05: ComprobanteViewer modal mocked
    await page.route('**/api/v1/pos/ordenes?*', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: [
            {
              id: 501,
              folio: 'ORD-EJEMPLO-01',
              estado: 'PENDIENTE_PAGO',
              canal: { codigo: 'WHATSAPP', nombre: 'WhatsApp' },
              referencia_cliente: 'Cliente WhatsApp (Ejemplo)',
              notas: 'Entrega a domicilio · Cuautla Centro (2.4 km · $35.00 MXN)',
              subtotal_mxn: '265.00',
              impuestos_mxn: '0.00',
              total_mxn: '265.00',
              creado_en: new Date().toISOString(),
              items: [
                { id: 1, nombre_snapshot: 'Orden de Quesabirrias', cantidad: 2, precio_unitario_mxn: '115.00', subtotal_mxn: '230.00', estado: 'ACTIVO', modificadores: [] },
                { id: 2, nombre_snapshot: 'Envío a domicilio', cantidad: 1, precio_unitario_mxn: '35.00', subtotal_mxn: '35.00', estado: 'ACTIVO', modificadores: [] },
              ],
              pagos: [],
              comprobante_pendiente: {
                id: 42,
                estado: 'PENDIENTE',
                mime_type: 'image/svg+xml',
                duplicado_detectado: false,
                creado_en: new Date().toISOString(),
                tiempo_estimado_sugerido_min: 18,
              },
            },
          ],
          meta: { current_page: 1, last_page: 1, total: 1 },
        }),
      })
    })
    await page.route('**/api/v1/pos/ordenes/501/comprobante', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'image/svg+xml',
        body: MOCK_RECEIPT_SVG,
      })
    })

    await page.locator('[data-tour="nav-ordenes"]').click()
    await page.waitForTimeout(800)
    const validarBtn = page.getByRole('button', { name: /validar comprobante/i }).first()
    if (await validarBtn.isVisible()) {
      await validarBtn.click()
      await page.waitForTimeout(800)
    }
    await shot(page, '05-pos-comprobante-visor.png')

    // Logout cleanly so test token is revoked
    await page.unrouteAll({ behavior: 'ignoreErrors' })
    const closeModal = page.getByRole('button', { name: /cerrar|cancelar/i }).first()
    if (await closeModal.isVisible()) {
      await closeModal.click().catch(() => {})
    }
    await page.getByRole('button', { name: /salir/i }).click().catch(() => {})
    await page.waitForTimeout(400)
    await posCtx.close()
  } finally {
    await browser.close()
  }
}

main().catch((err) => {
  console.error(err)
  process.exit(1)
})
