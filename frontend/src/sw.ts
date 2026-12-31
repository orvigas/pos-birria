import { clientsClaim } from 'workbox-core'
import { cleanupOutdatedCaches, createHandlerBoundToURL, precacheAndRoute } from 'workbox-precaching'
import { NavigationRoute, registerRoute } from 'workbox-routing'

interface SwClient {
  url: string
  focus?: () => Promise<SwClient>
}

interface SwPushEvent extends Event {
  data?: {
    json: () => {
      title?: string
      body?: string
      url?: string
      tag?: string
      orden_id?: number
      folio?: string
    }
    text: () => string
  } | null
  waitUntil: (promise: Promise<unknown>) => void
}

interface SwNotificationClickEvent extends Event {
  notification: {
    data?: { url?: string }
    close: () => void
  }
  waitUntil: (promise: Promise<unknown>) => void
}

interface SwScope {
  __WB_MANIFEST: Array<{ url: string; revision: string | null } | string>
  skipWaiting: () => void
  registration: {
    showNotification: (title: string, options?: Record<string, unknown>) => Promise<void>
  }
  clients: {
    matchAll: (options?: { type?: string; includeUncontrolled?: boolean }) => Promise<SwClient[]>
    openWindow: (url: string) => Promise<SwClient | null>
  }
  addEventListener: (type: string, listener: (event: Event) => void) => void
}

const sw = self as unknown as SwScope

// La versión nueva espera a que la app avise que no hay una venta en curso (ver main.ts)
sw.addEventListener('message', (event: Event) => {
  if ((event as Event & { data?: { type?: string } }).data?.type === 'SKIP_WAITING') sw.skipWaiting()
})
clientsClaim()
cleanupOutdatedCaches()
precacheAndRoute((self as unknown as SwScope).__WB_MANIFEST)

registerRoute(
  new NavigationRoute(createHandlerBoundToURL('index.html'), {
    denylist: [/^\/api\//, /^\/up$/, /^\/media\//],
  }),
)

sw.addEventListener('push', (rawEvent: Event) => {
  const event = rawEvent as SwPushEvent
  let title = 'Nuevo pedido en POS'
  let body = 'Tienes un nuevo pedido pendiente de atención.'
  let url = '/'
  let tag = 'pos-nuevo-pedido'

  if (event.data) {
    try {
      const payload = event.data.json()
      if (payload.title) title = payload.title
      if (payload.body) body = payload.body
      if (payload.url) url = payload.url
      if (payload.tag) tag = payload.tag
    } catch {
      const fallbackText = event.data.text()
      if (fallbackText) body = fallbackText
    }
  }

  event.waitUntil(
    sw.registration.showNotification(title, {
      body,
      icon: '/icon-192.png',
      badge: '/icon-192.png',
      tag,
      renotify: true,
      requireInteraction: true,
      vibrate: [200, 100, 200],
      data: { url },
    }),
  )
})

sw.addEventListener('notificationclick', (rawEvent: Event) => {
  const event = rawEvent as SwNotificationClickEvent
  event.notification.close()

  const targetUrl = event.notification.data?.url ?? '/'

  event.waitUntil(
    sw.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
      for (const client of clientList) {
        if (typeof client.focus === 'function') {
          return client.focus()
        }
      }
      return sw.clients.openWindow(targetUrl)
    }),
  )
})
