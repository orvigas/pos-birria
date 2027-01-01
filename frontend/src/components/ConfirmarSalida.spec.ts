// @vitest-environment jsdom
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import ConfirmarSalida from './ConfirmarSalida.vue'

const montar = (props: { pendientes?: number; offline?: boolean; fallo?: boolean } = {}) =>
  mount(ConfirmarSalida, { props: { pendientes: 0, offline: false, fallo: false, ...props } })
const boton = (w: ReturnType<typeof montar>, texto: string) => w.findAll('button').find((b) => b.text() === texto)!

describe('ConfirmarSalida (TKT-064)', () => {
  it('pide confirmación y permite quedarse', async () => {
    const w = montar()
    await boton(w, 'Quedarme').trigger('click')
    await boton(w, 'Cerrar sesión').trigger('click')
    expect(w.emitted('cancelar')).toHaveLength(1)
    expect(w.emitted('confirmar')).toHaveLength(1)
    expect(w.attributes('role')).toBe('dialog')
  })

  it('recibe el foco al abrir y Escape la cancela', async () => {
    const w = mount(ConfirmarSalida, { attachTo: document.body, props: { pendientes: 0, offline: false, fallo: false } })
    expect(document.activeElement?.textContent?.trim()).toBe('Quedarme')
    document.activeElement!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    expect(w.emitted('cancelar')).toHaveLength(1)
    w.unmount()
  })

  it('avisa de las ventas en cola sin impedir salir', () => {
    const w = montar({ pendientes: 2 })
    expect(w.text()).toContain('2 venta(s) sin sincronizar')
    expect(boton(w, 'Cerrar sesión').attributes('disabled')).toBeUndefined()
  })

  it('sin conexión no deja salir y explica por qué', () => {
    const w = montar({ offline: true })
    expect(w.text()).toContain('no podrías volver a entrar')
    expect(boton(w, 'Cerrar sesión').attributes('disabled')).toBeDefined()
  })

  it('explica el fallo cuando el servidor no respondió', () => {
    expect(montar({ fallo: true }).text()).toContain('sigue abierta')
  })
})
