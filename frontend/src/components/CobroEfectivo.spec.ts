// @vitest-environment jsdom
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import CobroEfectivo from './CobroEfectivo.vue'

const montar = (aPagarCentavos: number, modelValue: string | number = '') =>
  mount(CobroEfectivo, { props: { aPagarCentavos, modelValue } })
const etiquetas = (w: ReturnType<typeof montar>) => w.findAll('button').map((b) => b.text())

describe('CobroEfectivo (TKT-065)', () => {
  it('ofrece solo los billetes que alcanzan', () => {
    expect(etiquetas(montar(3000))).toEqual(['Exacto', '$100', '$200', '$500'])
    expect(etiquetas(montar(26500))).toEqual(['Exacto', '$500'])
    expect(etiquetas(montar(20000))).toEqual(['Exacto', '$500'])
    expect(etiquetas(montar(90000))).toEqual(['Exacto'])
  })

  it('llena lo recibido sin cobrar', async () => {
    const w = montar(26550)
    await w.findAll('button')[0]!.trigger('click')
    await w.findAll('button')[1]!.trigger('click')
    expect(w.emitted('update:modelValue')).toEqual([['265.50'], ['500.00']])
  })

  it('muestra el cambio y nunca negativo', () => {
    expect(montar(26500, '500').get('[data-testid="cambio"]').text()).toContain('$235.00')
    expect(montar(26500, '100').get('[data-testid="cambio"]').text()).toContain('$0.00')
  })
})
