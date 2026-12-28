import '@fontsource/epilogue/latin-600.css'
import '@fontsource/epilogue/latin-700.css'
import '@fontsource/epilogue/latin-800.css'
import '@fontsource/epilogue/latin-900.css'
import '@fontsource/plus-jakarta-sans/latin-400.css'
import '@fontsource/plus-jakarta-sans/latin-500.css'
import '@fontsource/plus-jakarta-sans/latin-600.css'
import '@fontsource/plus-jakarta-sans/latin-700.css'
import { createApp, h } from 'vue'
import App from './App.vue'
import RastreoView from './views/RastreoView.vue'
import { extraerTokenRastreo } from './rastreo'
import './style.css'

const rastreoToken = extraerTokenRastreo(window.location.pathname)

if (rastreoToken) {
  createApp({ render: () => h(RastreoView, { token: rastreoToken }) }).mount('#app')
} else {
  createApp(App).mount('#app')
}
