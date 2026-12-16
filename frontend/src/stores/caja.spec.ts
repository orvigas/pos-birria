import { describe, expect, it } from 'vitest'
import { calcularDiferenciaMxn } from './caja'

describe('calcularDiferenciaMxn', () => {
  it('calcula diferencia exacta en centavos sin errores de punto flotante', () => {
    expect(calcularDiferenciaMxn('650.25', '640.00')).toBe('-10.25')
    expect(calcularDiferenciaMxn('500.10', '500.10')).toBe('0.00')
    expect(calcularDiferenciaMxn('100.10', '100.30')).toBe('0.20')
  })
})
