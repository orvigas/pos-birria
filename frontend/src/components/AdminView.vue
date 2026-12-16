<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useAdminStore, type AdminProducto, type AdminUsuario } from '../stores/admin'
import { useAuthStore } from '../stores/auth'
import { useCatalogoStore } from '../stores/catalogo'

const auth = useAuthStore()
const admin = useAdminStore()
const catalogo = useCatalogoStore()

const subTab = ref<'productos' | 'usuarios'>(auth.hasPermission('catalogo.gestionar') ? 'productos' : 'usuarios')
const aviso = ref<string | null>(null)

// Form Producto
const prodId = ref<number | undefined>(undefined)
const prodNombre = ref('')
const prodSku = ref('')
const prodPrecio = ref('')
const prodCatId = ref<number | null>(null)

// Form Usuario
const usrId = ref<number | undefined>(undefined)
const usrNombre = ref('')
const usrEmail = ref('')
const usrPassword = ref('')
const usrPin = ref('')
const usrRol = ref<'administrador' | 'gerente' | 'cajero'>('cajero')

onMounted(async () => {
  await catalogo.hidratarDesdeDexie()
  if (auth.hasPermission('catalogo.gestionar')) {
    await admin.cargarProductos()
  }
  if (auth.hasPermission('seguridad.usuarios.gestionar')) {
    await admin.cargarUsuarios()
  }
})

function editarProducto(p: AdminProducto): void {
  prodId.value = p.id
  prodNombre.value = p.nombre
  prodSku.value = p.sku ?? ''
  prodPrecio.value = p.precio_base_mxn
  prodCatId.value = p.categorias[0]?.id ?? null
}

function limpiarProducto(): void {
  prodId.value = undefined
  prodNombre.value = ''
  prodSku.value = ''
  prodPrecio.value = ''
  prodCatId.value = null
}

async function submitProducto(): Promise<void> {
  if (!prodNombre.value.trim() || !prodPrecio.value) return
  try {
    await admin.guardarProducto({
      id: prodId.value,
      sku: prodSku.value.trim() || null,
      nombre: prodNombre.value.trim(),
      precio_base_mxn: prodPrecio.value,
      ...(prodCatId.value ? { categoria_ids: [prodCatId.value] } : {}),
      ...(catalogo.snapshot?.menus.length ? { menu_ids: catalogo.snapshot.menus.map((m) => m.id) } : {}),
    })
    aviso.value = prodId.value ? 'Producto actualizado y caché sincronizada.' : 'Producto creado y caché sincronizada.'
    limpiarProducto()
  } catch {
    // Error en admin.error
  }
}

function editarUsuario(u: AdminUsuario): void {
  usrId.value = u.id
  usrNombre.value = u.nombre
  usrEmail.value = u.email
  usrPassword.value = ''
  usrPin.value = ''
  usrRol.value = (u.roles[0] as 'administrador' | 'gerente' | 'cajero') ?? 'cajero'
}

function limpiarUsuario(): void {
  usrId.value = undefined
  usrNombre.value = ''
  usrEmail.value = ''
  usrPassword.value = ''
  usrPin.value = ''
  usrRol.value = 'cajero'
}

async function submitUsuario(): Promise<void> {
  if (!usrNombre.value.trim() || !usrEmail.value.trim()) return
  try {
    await admin.guardarUsuario({
      id: usrId.value,
      nombre: usrNombre.value.trim(),
      email: usrEmail.value.trim(),
      ...(usrPassword.value ? { password: usrPassword.value } : {}),
      ...(usrPin.value ? { pin: usrPin.value } : {}),
      rol: usrRol.value,
    })
    aviso.value = usrId.value ? 'Usuario actualizado.' : 'Usuario creado.'
    limpiarUsuario()
  } catch {
    // Error en admin.error
  }
}
</script>

<template>
  <section class="w-full max-w-5xl space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
      <div>
        <h2 class="text-base font-bold text-stone-100">Administración POS</h2>
        <p class="text-xs text-stone-400">Gestión de catálogo con invalidación automática de caché y control de usuarios/PIN.</p>
      </div>
      <div class="flex gap-2">
        <button
          v-if="auth.hasPermission('catalogo.gestionar')"
          type="button"
          class="min-h-10 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'productos' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'productos'"
        >
          Productos y Precios
        </button>
        <button
          v-if="auth.hasPermission('seguridad.usuarios.gestionar')"
          type="button"
          class="min-h-10 rounded-xl border px-3.5 text-xs font-bold cursor-pointer"
          :class="subTab === 'usuarios' ? 'border-birria-ambar bg-birria-guinda text-amber-100' : 'border-stone-700 bg-stone-950 text-stone-300'"
          @click="subTab = 'usuarios'"
        >
          Usuarios y PIN
        </button>
      </div>
    </div>

    <p v-if="aviso" class="rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200">{{ aviso }}</p>
    <p v-if="admin.error" class="rounded-xl border border-red-700/60 bg-red-950/50 px-4 py-2.5 text-xs text-red-200">{{ admin.error }}</p>

    <!-- Sub-vista Productos -->
    <div v-if="subTab === 'productos'" class="grid gap-4 lg:grid-cols-3">
      <form class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3" @submit.prevent="submitProducto">
        <h3 class="text-sm font-bold text-birria-dorado">{{ prodId ? 'Editar Producto' : 'Nuevo Producto' }}</h3>
        <input v-model="prodNombre" name="prod_nombre" required placeholder="Nombre del producto" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <input v-model="prodSku" name="prod_sku" placeholder="SKU opcional" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <input v-model="prodPrecio" name="prod_precio" required type="number" step="0.01" placeholder="Precio MXN" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <select v-model="prodCatId" name="prod_categoria" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100">
          <option :value="null">Categoría...</option>
          <option v-for="c in catalogo.categorias" :key="c.id" :value="c.id">{{ c.nombre }}</option>
        </select>
        <div class="flex gap-2">
          <button type="submit" :disabled="admin.loading" class="min-h-11 flex-1 rounded-xl bg-birria-guinda text-xs font-bold text-amber-100 cursor-pointer">
            {{ prodId ? 'Actualizar' : 'Crear Producto' }}
          </button>
          <button v-if="prodId" type="button" class="min-h-11 rounded-xl border border-stone-700 px-3 text-xs text-stone-300 cursor-pointer" @click="limpiarProducto">
            Cancelar
          </button>
        </div>
      </form>

      <div class="lg:col-span-2 rounded-2xl border border-stone-800 bg-stone-900/95 p-4 overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="border-b border-stone-800 text-stone-400">
            <tr>
              <th class="py-2">Producto</th>
              <th class="py-2">Tipo</th>
              <th class="py-2 text-right">Precio</th>
              <th class="py-2 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-800/70">
            <tr v-for="p in admin.productos" :key="p.id">
              <td class="py-2.5 font-semibold text-stone-100">{{ p.nombre }}</td>
              <td class="py-2.5 uppercase text-stone-400">{{ p.tipo }}</td>
              <td class="py-2.5 text-right font-bold tabular-nums text-birria-dorado">${{ p.precio_base_mxn }}</td>
              <td class="py-2.5 text-right space-x-2">
                <button type="button" class="text-amber-300 hover:underline cursor-pointer" @click="editarProducto(p)">Editar</button>
                <button v-if="p.sku !== 'SYS-CUSTOM'" type="button" class="text-red-400 hover:underline cursor-pointer" @click="admin.eliminarProducto(p.id)">Eliminar</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Sub-vista Usuarios y PIN -->
    <div v-else class="grid gap-4 lg:grid-cols-3">
      <form class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3" @submit.prevent="submitUsuario">
        <h3 class="text-sm font-bold text-birria-dorado">{{ usrId ? 'Editar Usuario' : 'Nuevo Usuario' }}</h3>
        <input v-model="usrNombre" name="usr_nombre" required placeholder="Nombre completo" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <input v-model="usrEmail" name="usr_email" required type="email" placeholder="Correo electrónico" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <input v-model="usrPassword" name="usr_password" :required="!usrId" type="password" placeholder="Contraseña (mín. 8)" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <input v-model="usrPin" name="usr_pin" type="password" inputmode="numeric" placeholder="PIN supervisor (4-16 dígitos)" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
        <select v-model="usrRol" name="usr_rol" class="min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100">
          <option value="cajero">Cajero</option>
          <option value="gerente">Gerente</option>
          <option value="administrador">Administrador</option>
        </select>
        <div class="flex gap-2">
          <button type="submit" :disabled="admin.loading" class="min-h-11 flex-1 rounded-xl bg-birria-guinda text-xs font-bold text-amber-100 cursor-pointer">
            {{ usrId ? 'Guardar Cambios' : 'Crear Usuario' }}
          </button>
          <button v-if="usrId" type="button" class="min-h-11 rounded-xl border border-stone-700 px-3 text-xs text-stone-300 cursor-pointer" @click="limpiarUsuario">
            Cancelar
          </button>
        </div>
      </form>

      <div class="lg:col-span-2 rounded-2xl border border-stone-800 bg-stone-900/95 p-4 overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="border-b border-stone-800 text-stone-400">
            <tr>
              <th class="py-2">Usuario</th>
              <th class="py-2">Rol</th>
              <th class="py-2">PIN</th>
              <th class="py-2 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-800/70">
            <tr v-for="u in admin.usuarios" :key="u.id">
              <td class="py-2.5">
                <p class="font-semibold text-stone-100">{{ u.nombre }}</p>
                <p class="text-[11px] text-stone-400">{{ u.email }}</p>
              </td>
              <td class="py-2.5 uppercase text-stone-300">{{ u.roles.join(', ') }}</td>
              <td class="py-2.5">
                <span :class="u.tiene_pin ? 'text-emerald-300' : 'text-stone-500'">
                  {{ u.tiene_pin ? 'Configurado' : 'Sin PIN' }}
                </span>
              </td>
              <td class="py-2.5 text-right space-x-2">
                <button type="button" class="text-amber-300 hover:underline cursor-pointer" @click="editarUsuario(u)">Editar</button>
                <button v-if="u.id !== auth.usuario?.id" type="button" class="text-red-400 hover:underline cursor-pointer" @click="admin.eliminarUsuario(u.id)">Eliminar</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </section>
</template>
