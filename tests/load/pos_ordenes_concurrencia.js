import http from 'k6/http'
import { check, sleep } from 'k6'

const API_BASE = __ENV.API_BASE_URL || 'http://api.pos-birria.localhost/api/v1'
const TOKEN = __ENV.POS_TOKEN || ''
const TERMINAL_ID = __ENV.TERMINAL_ID || '1'
const CANAL_VENTA_ID = Number(__ENV.CANAL_VENTA_ID || '1')
const PRODUCTO_ID = Number(__ENV.PRODUCTO_ID || '1')

export const options = {
  vus: 5,
  iterations: 20,
  thresholds: {
    http_req_failed: ['rate<0.05'],
    http_req_duration: ['p(95)<800'],
  },
}

export default function () {
  if (!TOKEN) {
    const health = http.get(`${API_BASE}/health`)
    check(health, { 'health ok sin token': (r) => r.status === 200 })
    return
  }

  // Mismo client_uuid para validar idempotencia bajo ráfaga concurrente (no debe crear duplicados ni 500)
  const payload = JSON.stringify({
    client_uuid: '00000000-0000-4000-8000-000000000999',
    canal_venta_id: CANAL_VENTA_ID,
    referencia_cliente: 'k6-idempotencia',
    items: [{ producto_id: PRODUCTO_ID, cantidad: 1 }],
  })

  const res = http.post(`${API_BASE}/pos/ordenes`, payload, {
    headers: {
      Authorization: `Bearer ${TOKEN}`,
      'X-Terminal-ID': TERMINAL_ID,
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
  })

  check(res, {
    'sin error 5xx': (r) => r.status < 500,
    'idempotente 200/201/422': (r) => r.status === 200 || r.status === 201 || r.status === 422,
  })

  sleep(0.2)
}
