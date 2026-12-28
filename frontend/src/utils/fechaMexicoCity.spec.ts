import { afterEach, describe, expect, it, vi } from 'vitest'
import { fechaHoyMexicoCity, inicioMesMexicoCity, restarDiasMexicoCity } from './fechaMexicoCity'

describe('fechaMexicoCity', () => {
  afterEach(() => {
    vi.useRealTimers()
  })

  it('devuelve la fecha local de America/Mexico_City después de las 18:00 CST (01:30 UTC del día siguiente)', () => {
    vi.useFakeTimers()
    vi.setSystemTime(new Date('2026-12-28T01:30:00Z'))

    expect(fechaHoyMexicoCity()).toBe('2026-12-27')
    expect(inicioMesMexicoCity()).toBe('2026-12-01')
    expect(restarDiasMexicoCity(6)).toBe('2026-12-21')
  })

  it('cambia de día al cruzar medianoche en America/Mexico_City (06:00 UTC)', () => {
    vi.useFakeTimers()
    vi.setSystemTime(new Date('2026-12-28T06:05:00Z'))

    expect(fechaHoyMexicoCity()).toBe('2026-12-28')
  })
})
