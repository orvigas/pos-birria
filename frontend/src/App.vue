<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'
import AdminView from './components/AdminView.vue'
import CajaView from './components/CajaView.vue'
import CatalogoView from './components/CatalogoView.vue'
import LoginView from './components/LoginView.vue'
import OrdenesView from './components/OrdenesView.vue'
import { useAuthStore } from './stores/auth'
import { useOrdenesStore } from './stores/ordenes'
import { useSystemStore } from './stores/system'

const system = useSystemStore()
const auth = useAuthStore()
const ordenes = useOrdenesStore()
const activeTab = ref<'caja' | 'catalogo' | 'ordenes' | 'admin'>('caja')

function onOnline(): void {
  system.syncOnlineState()
  if (auth.isAuthenticated) {
    void ordenes.sincronizarPendientes()
  }
}

onMounted(() => {
  auth.hydrateFromStorage()
  window.addEventListener('online', onOnline)
  window.addEventListener('offline', system.syncOnlineState)
  void system.checkHealth()
})

onUnmounted(() => {
  window.removeEventListener('online', onOnline)
  window.removeEventListener('offline', system.syncOnlineState)
})
</script>

<template>
  <div class="min-h-screen bg-gradient-to-b from-birria-guinda-dark via-stone-950 to-stone-950 text-stone-100">
    <header class="border-b border-birria-ambar/20 bg-stone-950/80 px-4 py-3 backdrop-blur">
      <div class="mx-auto flex max-w-5xl items-center justify-between gap-3">
        <div>
          <p class="text-xs font-semibold uppercase tracking-widest text-birria-dorado">
            Birriería El Muñeco
          </p>
          <p class="text-sm font-bold text-stone-100">POS PWA Offline-First</p>
        </div>

        <div class="flex items-center gap-2 sm:gap-3">
          <nav v-if="auth.isAuthenticated" class="flex items-center gap-1.5">
            <button
              type="button"
              class="min-h-11 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
              :class="activeTab === 'caja' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'caja'"
            >
              Caja
            </button>
            <button
              type="button"
              class="min-h-11 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
              :class="activeTab === 'catalogo' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'catalogo'"
            >
              Catálogo
            </button>
            <button
              type="button"
              class="min-h-11 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
              :class="activeTab === 'ordenes' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'ordenes'"
            >
              Órdenes{{ ordenes.pendientesCount > 0 ? ` (${ordenes.pendientesCount})` : '' }}
            </button>
            <button
              v-if="auth.hasPermission('catalogo.gestionar') || auth.hasPermission('seguridad.usuarios.gestionar')"
              type="button"
              class="min-h-11 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
              :class="activeTab === 'admin' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-900 text-stone-300'"
              @click="activeTab = 'admin'"
            >
              Admin
            </button>
          </nav>

          <span
            class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold"
            :class="system.isOnline ? 'border border-emerald-700/50 bg-emerald-950 text-emerald-300' : 'border border-amber-700/50 bg-amber-950 text-amber-300'"
          >
            <span class="h-2 w-2 rounded-full" :class="system.isOnline ? 'bg-emerald-400' : 'bg-amber-400'" />
            {{ system.isOnline ? 'En línea' : 'Offline' }}
          </span>

          <template v-if="auth.isAuthenticated">
            <span class="hidden text-xs text-stone-300 md:inline">
              {{ auth.usuario?.nombre }} · {{ auth.terminal?.codigo }}
            </span>
            <button
              type="button"
              :disabled="auth.loading"
              class="min-h-11 rounded-xl border border-stone-700 bg-stone-900 px-3.5 text-xs font-semibold text-stone-200 hover:bg-stone-800 cursor-pointer"
              @click="auth.logout"
            >
              Salir
            </button>
          </template>
        </div>
      </div>
    </header>

    <main class="mx-auto flex max-w-5xl flex-col items-center justify-center p-4 sm:p-6">
      <LoginView v-if="!auth.isAuthenticated" />
      <CajaView v-else-if="activeTab === 'caja'" />
      <CatalogoView v-else-if="activeTab === 'catalogo'" />
      <OrdenesView v-else-if="activeTab === 'ordenes'" />
      <AdminView v-else />
    </main>
  </div>
</template>
