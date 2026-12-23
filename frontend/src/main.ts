import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { registerSW } from 'virtual:pwa-register'
import App from './App.vue'
import { installGlobalErrorHandlers } from './services/errorReporter'
import { useAuthStore } from './stores/auth'
import { useSystemStore } from './stores/system'
import './style.css'

registerSW({ immediate: true })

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
