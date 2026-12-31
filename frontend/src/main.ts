import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { registerSW } from 'virtual:pwa-register'
import App from './App.vue'
import { installGlobalErrorHandlers } from './services/errorReporter'
import { aplicarAlQuedarLibre } from './services/actualizacion'
import { useAuthStore } from './stores/auth'
import { useOrdenesStore } from './stores/ordenes'
import { useSystemStore } from './stores/system'
import './style.css'

const app = createApp(App)
const pinia = createPinia()
app.use(pinia)

installGlobalErrorHandlers(app, () => {
  const auth = useAuthStore(pinia)
  const system = useSystemStore(pinia)
  return {
    token: auth.token,
    terminalId: auth.terminal?.id ?? null,
    isOnline: system.isOnline,
  }
})

app.mount('#app')

const actualizar = registerSW({
  immediate: true,
  onNeedRefresh() {
    const system = useSystemStore(pinia)
    const ordenes = useOrdenesStore(pinia)
    system.actualizacionPendiente = true
    useAuthStore(pinia).hydrateFromStorage()
    // El borrador se restaura antes de decidir, para no recargar sobre una venta recién recuperada
    void ordenes.restaurarBorrador().finally(() => {
      aplicarAlQuedarLibre(
        () => ordenes.carrito.length > 0 || ordenes.loading || ordenes.syncing || system.cobroAbierto,
        () => void actualizar(true),
      )
    })
  },
})
