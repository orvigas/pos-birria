<script setup lang="ts">
import { onMounted, onUnmounted } from 'vue'
import { useSystemStore } from './stores/system'

const system = useSystemStore()

onMounted(() => {
  window.addEventListener('online', system.syncOnlineState)
  window.addEventListener('offline', system.syncOnlineState)
  void system.checkHealth()
})

onUnmounted(() => {
  window.removeEventListener('online', system.syncOnlineState)
  window.removeEventListener('offline', system.syncOnlineState)
})
</script>

<template>
  <main class="min-h-screen bg-gradient-to-b from-birria-guinda-dark via-stone-950 to-stone-950 p-6 flex items-center justify-center">
    <section class="w-full max-w-lg rounded-2xl border border-birria-ambar/30 bg-stone-900/90 p-6 shadow-2xl">
      <header class="flex items-center justify-between gap-4 border-b border-stone-800 pb-4">
        <div>
          <p class="text-xs font-semibold uppercase tracking-widest text-birria-dorado">
            Birriería El Muñeco
          </p>
          <h1 class="text-2xl font-bold text-stone-50">
            POS PWA Offline-First
          </h1>
        </div>
        <span
          class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold"
          :class="system.isOnline ? 'bg-emerald-950 text-emerald-300 border border-emerald-700/50' : 'bg-amber-950 text-amber-300 border border-amber-700/50'"
        >
          <span class="h-2 w-2 rounded-full" :class="system.isOnline ? 'bg-emerald-400' : 'bg-amber-400'" />
          {{ system.isOnline ? 'En línea' : 'Modo Offline' }}
        </span>
      </header>

      <div class="mt-5 space-y-3 text-sm">
        <div class="flex items-center justify-between rounded-xl bg-stone-950/80 px-4 py-3 border border-stone-800">
          <span class="text-stone-400">API REST</span>
          <span class="font-mono text-xs text-stone-200">{{ system.apiBaseUrl }}</span>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div class="rounded-xl bg-stone-950/80 p-3 border border-stone-800">
            <p class="text-xs text-stone-400">PostgreSQL 16</p>
            <p class="mt-1 font-semibold tabular-nums" :class="system.health?.checks.database ? 'text-emerald-400' : 'text-stone-400'">
              {{ system.health ? (system.health.checks.database ? 'Conectado' : 'Error') : 'Verificando...' }}
            </p>
          </div>
          <div class="rounded-xl bg-stone-950/80 p-3 border border-stone-800">
            <p class="text-xs text-stone-400">Redis 7</p>
            <p class="mt-1 font-semibold tabular-nums" :class="system.health?.checks.redis ? 'text-emerald-400' : 'text-stone-400'">
              {{ system.health ? (system.health.checks.redis ? 'Conectado' : 'Error') : 'Verificando...' }}
            </p>
          </div>
        </div>

        <p v-if="system.errorMessage" class="rounded-xl border border-amber-700/50 bg-amber-950/40 px-4 py-2 text-xs text-amber-200">
          Estado API: {{ system.errorMessage }} (la PWA sigue operativa en modo local)
        </p>
      </div>

      <footer class="mt-6 flex items-center justify-between gap-3">
        <span class="text-xs text-stone-500">Fase 1 · Infraestructura Base</span>
        <button
          type="button"
          :disabled="system.loading"
          class="min-h-11 min-w-36 rounded-xl bg-birria-guinda px-4 py-2.5 text-sm font-semibold text-amber-100 border border-birria-ambar/40 hover:bg-birria-guinda-dark disabled:opacity-50 transition cursor-pointer"
          @click="system.checkHealth"
        >
          {{ system.loading ? 'Consultando...' : 'Verificar salud' }}
        </button>
      </footer>
    </section>
  </main>
</template>
