import { describe, expect, it, vi } from 'vitest'
import { nextTick, ref } from 'vue'
import { aplicarAlQuedarLibre } from './actualizacion'

describe('actualización de la app sin interrumpir la venta', () => {
  it('se aplica de inmediato si no hay venta en curso', () => {
    const aplicar = vi.fn()

    aplicarAlQuedarLibre(() => false, aplicar)

    expect(aplicar).toHaveBeenCalledTimes(1)
  })

  it('espera a que la venta termine y se aplica una sola vez', async () => {
    const ocupado = ref(true)
    const aplicar = vi.fn()

    aplicarAlQuedarLibre(() => ocupado.value, aplicar)
    expect(aplicar).not.toHaveBeenCalled()

    ocupado.value = false
    await nextTick()
    ocupado.value = true
    await nextTick()
    ocupado.value = false
    await nextTick()

    expect(aplicar).toHaveBeenCalledTimes(1)
  })
})
