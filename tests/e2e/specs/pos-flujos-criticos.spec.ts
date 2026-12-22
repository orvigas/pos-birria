import { expect, test } from '@playwright/test'

const ADMIN_EMAIL = process.env.E2E_ADMIN_EMAIL || 'admin@birriaelmuneco.local'
const ADMIN_PASSWORD = process.env.E2E_ADMIN_PASSWORD || ''
const TERMINAL = process.env.E2E_TERMINAL || 'CAJA-01'

test.describe('POS Birria — Flujos Críticos E2E', () => {
  test('pantalla de login carga correctamente con terminal prellenada', async ({ page }) => {
    await page.goto('/')
    await expect(page.getByText(/acceso|terminal/i).first()).toBeVisible()
    await expect(page.locator('input[type="email"]')).toBeVisible()
    await expect(page.locator('input[type="password"]')).toBeVisible()
  })

  test('flujo completo admin: login, navegación por pestañas, menú agrupado y asistente', async ({ page }) => {
    test.skip(!ADMIN_PASSWORD, 'Define E2E_ADMIN_PASSWORD para ejecutar flujos autenticados.')

    await page.goto('/')
    await page.locator('input[type="email"]').fill(ADMIN_EMAIL)
    await page.locator('input[type="password"]').fill(ADMIN_PASSWORD)
    const terminalInput = page.locator('input[placeholder*="CAJA"], input[name*="terminal"]').first()
    if (await terminalInput.isVisible()) {
      await terminalInput.fill(TERMINAL)
    }
    await page.getByRole('button', { name: /entrar|iniciar/i }).click()

    await expect(page.getByRole('button', { name: /catálogo/i })).toBeVisible({ timeout: 10000 })
    await page.getByRole('button', { name: /catálogo/i }).click()
    await expect(page.getByRole('button', { name: /todos los menús/i })).toBeVisible()

    // Verificar asistente interactivo bajo demanda (TKT-029)
    const helpBtn = page.getByRole('button', { name: /ayuda/i })
    if (await helpBtn.isVisible()) {
      await helpBtn.click()
      await expect(page.getByPlaceholder(/escribe tu duda/i)).toBeVisible()
      await page.getByRole('button', { name: /cerrar/i }).first().click()
    }
  })

  test('resiliencia offline: la app conserva su shell PWA sin red', async ({ page, context }) => {
    await page.goto('/')
    await expect(page.locator('#app')).toBeVisible()
    await context.setOffline(true)
    await expect(page.getByText(/sin conexión|offline/i).first()).toBeVisible({ timeout: 5000 })
    await context.setOffline(false)
  })
})
