import { describe, expect, it } from 'vitest'
import { PosBirriaDatabase } from './dexie'

describe('PosBirriaDatabase', () => {
  it('define los almacenes Offline-First requeridos en Fase 1', () => {
    const db = new PosBirriaDatabase('pos-birria-test')
    const tableNames = db.tables.map((t) => t.name).sort()
    expect(tableNames).toEqual(['active_shift', 'cart_draft', 'catalog', 'pending_sales'])
  })
})
