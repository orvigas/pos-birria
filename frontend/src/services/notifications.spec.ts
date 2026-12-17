import { describe, expect, it } from 'vitest'
import { playNewOrderChime, urlBase64ToUint8Array } from './notifications'

describe('notifications service', () => {
  it('convierte una clave VAPID base64url a Uint8Array correctamente', () => {
    // "Hello-World" en base64url: SGVsbG8tV29ybGQ
    const bytes = urlBase64ToUint8Array('SGVsbG8tV29ybGQ')
    expect(bytes).toBeInstanceOf(Uint8Array)
    expect(new TextDecoder().decode(bytes)).toBe('Hello-World')
  })

  it('playNewOrderChime maneja entorno sin AudioContext sin lanzar error', () => {
    expect(() => playNewOrderChime()).not.toThrow()
  })
})
