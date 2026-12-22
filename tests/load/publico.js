import http from 'k6/http'
import { check, sleep } from 'k6'

const API_BASE = __ENV.API_BASE_URL || 'http://api.pos-birria.localhost/api/v1'

// 429 Too Many Requests es comportamiento esperado bajo ráfaga desde una misma IP (throttle:publico).
const publicExpectedStatuses = http.expectedStatuses(200, 304, 429)

export const options = {
  stages: [
    { duration: '10s', target: 10 },
    { duration: '20s', target: 25 },
    { duration: '5s', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<500'],
  },
}

export default function () {
  const health = http.get(`${API_BASE}/health`)
  check(health, { 'health 200': (r) => r.status === 200 })

  const pubCatalogo = http.get(`${API_BASE}/publico/catalogo`, {
    responseCallback: publicExpectedStatuses,
  })
  check(pubCatalogo, {
    'publico catalogo 200 o 429': (r) => r.status === 200 || r.status === 429,
  })

  const etag = pubCatalogo.headers['Etag'] || pubCatalogo.headers['ETag']
  if (etag) {
    const cached = http.get(`${API_BASE}/publico/catalogo`, {
      headers: { 'If-None-Match': etag },
      responseCallback: publicExpectedStatuses,
    })
    check(cached, { 'publico catalogo 304 o 429': (r) => r.status === 304 || r.status === 429 })
  }

  const pubCfg = http.get(`${API_BASE}/publico/configuracion`, {
    responseCallback: publicExpectedStatuses,
  })
  check(pubCfg, {
    'publico configuracion 200 o 429': (r) => r.status === 200 || r.status === 429,
  })

  sleep(0.3)
}
