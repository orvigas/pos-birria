<script setup lang="ts">
import { ref } from 'vue'
import { AlertTriangle, Lock, LogIn, Mail, Monitor } from '@lucide/vue'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()

const email = ref('')
const password = ref('')
const terminalCodigo = ref('CAJA-01')

async function submitLogin() {
  await auth.login(email.value, password.value, terminalCodigo.value)
}
</script>

<template>
  <section class="w-full max-w-md overflow-hidden rounded-2xl border border-birria-ambar/30 bg-stone-900/95 shadow-2xl">
    <header class="border-b border-stone-800 bg-gradient-to-b from-birria-guinda to-birria-guinda-dark px-6 pb-5 pt-6 text-center">
      <img
        src="/logo-birria.webp"
        alt="Birriería El Muñeco"
        class="mx-auto h-24 w-auto object-contain drop-shadow-lg"
      />
      <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-birria-dorado">
        Birriería El Muñeco
      </p>
      <h1 class="mt-1 text-2xl font-bold text-stone-50">
        Acceso a Terminal POS
      </h1>
    </header>

    <form class="space-y-4 p-6" @submit.prevent="submitLogin">
      <div>
        <label for="email" class="inline-flex items-center gap-1.5 text-xs font-medium text-stone-300">
          <Mail class="h-3.5 w-3.5 shrink-0 text-birria-dorado" />
          <span>Correo electrónico</span>
        </label>
        <input
          id="email"
          v-model="email"
          type="email"
          required
          autocomplete="username"
          class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3.5 text-sm text-stone-100 focus:border-birria-ambar focus:outline-none"
          placeholder="cajero@birriaelmuneco.com"
        />
      </div>

      <div>
        <label for="password" class="inline-flex items-center gap-1.5 text-xs font-medium text-stone-300">
          <Lock class="h-3.5 w-3.5 shrink-0 text-birria-dorado" />
          <span>Contraseña</span>
        </label>
        <input
          id="password"
          v-model="password"
          type="password"
          required
          autocomplete="current-password"
          class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3.5 text-sm text-stone-100 focus:border-birria-ambar focus:outline-none"
        />
      </div>

      <div>
        <label for="terminal" class="inline-flex items-center gap-1.5 text-xs font-medium text-stone-300">
          <Monitor class="h-3.5 w-3.5 shrink-0 text-birria-dorado" />
          <span>Código de Terminal</span>
        </label>
        <input
          id="terminal"
          v-model="terminalCodigo"
          type="text"
          required
          class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3.5 font-mono text-sm uppercase text-stone-100 focus:border-birria-ambar focus:outline-none"
        />
      </div>

      <p v-if="auth.error" class="flex items-start gap-2 rounded-xl border border-red-700/60 bg-red-950/60 px-3.5 py-2.5 text-xs text-red-200">
        <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-red-300" />
        <span>{{ auth.error }}</span>
      </p>

      <button
        type="submit"
        :disabled="auth.loading"
        class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border border-birria-ambar/50 bg-birria-guinda px-4 py-3 text-sm font-bold text-amber-100 hover:bg-birria-guinda-dark disabled:opacity-50 transition cursor-pointer"
      >
        <LogIn class="h-4 w-4 shrink-0" />
        <span>{{ auth.loading ? 'Ingresando...' : 'Iniciar Sesión' }}</span>
      </button>
    </form>
  </section>
</template>
