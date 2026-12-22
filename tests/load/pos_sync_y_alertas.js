import http from 'k6/http'
import { check, sleep } from 'k6'

const API_BASE = __ENV.API_BASE_URL || 'http://api.pos-birria.localhost/api/v1'
const TOKEN = __ENV.POS_TOKEN || ''
const TERMINAL_ID = __ENV.TERMINAL_ID || '1'

export const options = {
  vus: 10,
  duration: '20s',
  thresholds: {
    http_req_failed: ['rate<0.02'],
    http_req_duration: ['p(95)<600'],
  },
}

export default function () {
  if (!TOKEN) {
    const health = http.get(`${API_BASE}/health`)
    check(health, { 'health 200': (r) => r.status === 200 })
    sleep(0.5)
    return
  }

  const headers = {
    Authorization: `Bearer ${TOKEN}`,
    'X-Terminal-ID': TERMINAL_ID,
    Accept: 'application/json',
  }

  const sync = http.get(`${API_BASE}/catalogo/sync`, { headers })
  check(sync, { 'catalogo sync 200/304': (r) => r.status === 200 || r.status === 304 })

  const alertas = http.get(`${API_BASE}/pos/ordenes/alertas`, { headers })
  check(alertas, { 'ordenes alertas 200/304': (r) => r.status === 200 || r.status === 304 })

  sleep(0.4)
}
