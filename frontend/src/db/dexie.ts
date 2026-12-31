import Dexie, { type EntityTable } from 'dexie'

export interface CatalogCacheRecord {
  key: string
  payload: unknown
  etag?: string
  updatedAt: string
}

export interface PendingSaleRecord {
  clientUuid: string
  payload: unknown
  createdAt: string
  attempts: number
  lastError?: string
  /** error_code de la API en el último intento (campo sin índice). */
  errorCode?: string | null
  /** El servidor respondió con un rechazo definitivo; permite descartarla. */
  rechazada?: boolean
  totalCentavos?: number
}

export interface ActiveShiftRecord {
  id: number
  terminalId: string
  horarioId?: number | null
  openedAt: string
  openingAmountCents: number
}

export class PosBirriaDatabase extends Dexie {
  catalog!: EntityTable<CatalogCacheRecord, 'key'>
  pending_sales!: EntityTable<PendingSaleRecord, 'clientUuid'>
  active_shift!: EntityTable<ActiveShiftRecord, 'id'>

  constructor(name = 'pos-birria-db') {
    super(name)
    this.version(1).stores({
      catalog: 'key, updatedAt',
      pending_sales: 'clientUuid, createdAt, attempts',
      active_shift: 'id, terminalId, openedAt',
    })
  }
}

export const posDb = new PosBirriaDatabase()
