<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import {
  AlertTriangle,
  ArrowRight,
  Beef,
  ChevronDown,
  ChevronUp,
  Clock,
  ExternalLink,
  Flame,
  Images,
  Mail,
  MessageCircle,
  Minus,
  Phone,
  Plus,
  Share2,
  ShoppingBag,
  Star,
  Tag,
  UtensilsCrossed,
  X,
} from '@lucide/vue'
import {
  cargarCatalogoPublico,
  formatearDias,
  imagenFallbackProducto,
  mensajeEstadoServicio,
  resolverMenuInicialId,
  servicioCerradoHoy,
  type PublicCatalogoData,
  type PublicProducto,
} from './catalog'
import { compartirPagina, enlaceWhatsapp, leerContacto } from './contacto'
import { cargarFacebookFeed, formatearFechaRelativa, type PublicFacebookPost } from './facebook'

interface MiniCartItem {
  id: number
  nombre: string
  precio_mxn: string
  cantidad: number
}

const catalogo = ref<PublicCatalogoData>({ menus: [], promociones: [] })
const facebookPosts = ref<PublicFacebookPost[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const menusAbiertos = ref<Record<number, boolean>>({})

const cfgNegocio = computed(() => catalogo.value.configuracion ?? {})
const estadoServicio = computed(() => catalogo.value.estado_servicio)
const pedidosCerradosHoy = computed(() => servicioCerradoHoy(estadoServicio.value))
const avisoEstadoServicio = computed(() => mensajeEstadoServicio(estadoServicio.value))
const negocioNombre = computed(() => cfgNegocio.value['negocio.nombre'] || 'Birriería El Muñeco')
const contacto = computed(() => leerContacto(cfgNegocio.value))
const mapsEmbedUrl = computed(() => {
  const lat = cfgNegocio.value['negocio.latitud'] || '18.81823603166285'
  const lng = cfgNegocio.value['negocio.longitud'] || '-98.96914471124853'
  return `https://maps.google.com/maps?q=${encodeURIComponent(`${lat},${lng}`)}&z=16&output=embed`
})

// Mini-carrito hacia WhatsApp (compatible con QuickOrderParser)
const carrito = ref<MiniCartItem[]>([])
const carritoAbierto = ref(false)

const totalItemsCarrito = computed(() => carrito.value.reduce((acc, i) => acc + i.cantidad, 0))
const totalPesosCarrito = computed(() =>
  carrito.value
    .reduce((acc, i) => acc + Math.round(Number(i.precio_mxn) * 100) * i.cantidad, 0)
    / 100,
)

function agregarAlCarrito(prod: PublicProducto): void {
  const existing = carrito.value.find((i) => i.id === prod.id)
  if (existing) {
    existing.cantidad += 1
  } else {
    carrito.value.push({
      id: prod.id,
      nombre: prod.nombre,
      precio_mxn: prod.precio_mxn,
      cantidad: 1,
    })
  }
}

function cambiarCantidadCarrito(prodId: number, delta: number): void {
  const idx = carrito.value.findIndex((i) => i.id === prodId)
  if (idx === -1) return
  const next = carrito.value[idx].cantidad + delta
  if (next <= 0) {
    carrito.value.splice(idx, 1)
  } else {
    carrito.value[idx].cantidad = next
  }
}

function whatsappCarritoUrl(): string | undefined {
  const itemsStr = carrito.value.map((i) => `${i.cantidad}x ${i.nombre}`).join(', ')
  return whatsappUrl(`Pedido: ${itemsStr}`)
}

// Modal de detalle y galería
const productoDetalle = ref<PublicProducto | null>(null)
const imagenActivaUrl = ref<string>('')
const avisoPrivacidadAbierto = ref(false)

function whatsappUrl(mensaje: string): string | undefined {
  return enlaceWhatsapp(contacto.value.bot, mensaje)
}

function toggleMenu(menuId: number): void {
  menusAbiertos.value[menuId] = !menusAbiertos.value[menuId]
}

function abrirDetalle(prod: PublicProducto): void {
  productoDetalle.value = prod
  imagenActivaUrl.value = prod.imagenes[0]?.url ?? imagenFallbackProducto(prod)
}

async function onCompartirPagina(): Promise<void> {
  const urlActual = typeof window !== 'undefined' ? window.location.href : 'https://birriaelmuneco.com'
  await compartirPagina({
    title: negocioNombre.value,
    text: `Conoce el menú y promociones de ${negocioNombre.value}.`,
    url: urlActual,
  })
}

onMounted(async () => {
  void cargarFacebookFeed(6).then((feed) => {
    facebookPosts.value = feed.posts
  })

  try {
    const data = await cargarCatalogoPublico()
    catalogo.value = data
    // Expande el menú vigente según menu_vigente_ids (con fallback al primer menú)
    const inicialId = resolverMenuInicialId(data)
    if (inicialId !== null) {
      menusAbiertos.value[inicialId] = true
    }
  } catch (err) {
    error.value = err instanceof Error ? err.message : 'Error cargando el menú.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="min-h-screen bg-linear-to-b from-[#2b0505] via-[#1a0505] to-stone-950 text-birria-crema">
    <!-- Header fijo -->
    <header class="sticky top-0 z-40 border-b border-amber-500/20 bg-[#1a0505]/90 backdrop-blur">
      <div class="mx-auto flex max-w-6xl items-center justify-between gap-2 px-3 py-3 sm:gap-4 sm:px-4">
        <a href="#inicio" class="flex shrink-0 items-center gap-2 sm:gap-3">
          <img src="/img/logo-birria.webp" alt="Birriería El Muñeco" class="h-10 w-auto shrink-0 object-contain drop-shadow sm:h-11" />
          <div>
            <p class="whitespace-nowrap text-[10px] font-bold uppercase tracking-widest text-amber-400 sm:text-[11px]">Tradición al comal</p>
            <p class="whitespace-nowrap text-xs font-extrabold text-amber-50 sm:text-sm">Birriería El Muñeco</p>
          </div>
        </a>

        <nav class="hidden items-center gap-6 whitespace-nowrap text-xs font-semibold text-amber-100/90 lg:flex">
          <a href="#menus" class="hover:text-amber-300">Menús</a>
          <a v-if="catalogo.promociones.length" href="#promociones" class="hover:text-amber-300">Promociones</a>
          <a href="#ritual" class="hover:text-amber-300">Nuestra Birria</a>
          <a href="#ubicacion" class="hover:text-amber-300">Ubicación</a>
        </nav>

        <div class="flex shrink-0 items-center gap-2 sm:gap-2.5">
          <a
            v-if="contacto.facebookUrl"
            :href="contacto.facebookUrl"
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Facebook de Birriería El Muñeco"
            title="Facebook"
            class="hidden h-9 w-9 items-center justify-center rounded-xl border border-amber-500/25 bg-stone-900/70 text-amber-200 transition hover:border-amber-400/60 hover:text-amber-300 sm:inline-flex"
          >
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
              <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
            </svg>
          </a>
          <a
            v-if="contacto.instagramUrl"
            :href="contacto.instagramUrl"
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Instagram de Birriería El Muñeco"
            title="Instagram"
            class="hidden h-9 w-9 items-center justify-center rounded-xl border border-amber-500/25 bg-stone-900/70 text-amber-200 transition hover:border-amber-400/60 hover:text-amber-300 sm:inline-flex"
          >
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
              <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z" />
            </svg>
          </a>

          <button
            v-if="contacto.bot && pedidosCerradosHoy"
            type="button"
            disabled
            title="Sin servicio disponible por hoy"
            class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-xl bg-stone-700 px-3 py-2 text-xs font-extrabold text-stone-300 opacity-60 cursor-not-allowed sm:px-4"
          >
            <MessageCircle class="h-4 w-4 shrink-0" />
            <span>Pedir por WhatsApp</span>
          </button>
          <a
            v-else-if="contacto.bot"
            :href="whatsappUrl('Hola Birriería El Muñeco, quiero hacer un pedido.')"
            target="_blank"
            rel="noopener"
            class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-xl bg-[#25D366] px-3 py-2 text-xs font-extrabold text-stone-950 hover:brightness-110 transition sm:px-4"
          >
            <MessageCircle class="h-4 w-4 shrink-0" />
            <span>Pedir por WhatsApp</span>
          </a>
        </div>
      </div>
    </header>

    <!-- Banner Estado de Servicio (Cierre Anticipado / Día Cerrado / Horario Especial) -->
    <div
      v-if="avisoEstadoServicio && pedidosCerradosHoy"
      role="status"
      class="border-b border-red-500/40 bg-red-950/90 px-4 py-3 text-center text-xs sm:text-sm font-bold text-red-100"
    >
      <div class="mx-auto flex max-w-4xl items-center justify-center gap-2">
        <AlertTriangle class="h-4 w-4 shrink-0 text-amber-300" />
        <span>{{ avisoEstadoServicio }}</span>
      </div>
    </div>
    <div
      v-else-if="avisoEstadoServicio && estadoServicio?.tipo === 'horario_especial'"
      role="status"
      class="border-b border-amber-500/40 bg-amber-950/85 px-4 py-3 text-center text-xs sm:text-sm font-semibold text-amber-100"
    >
      <div class="mx-auto flex max-w-4xl items-center justify-center gap-2">
        <Clock class="h-4 w-4 shrink-0 text-amber-300" />
        <span>
          <strong class="text-amber-300">Horario especial hoy ({{ estadoServicio.hora_inicio }} – {{ estadoServicio.hora_fin }}):</strong>
          {{ avisoEstadoServicio }}
        </span>
      </div>
    </div>

    <!-- Hero -->
    <section
      id="inicio"
      class="relative overflow-hidden border-b border-amber-500/20"
      style="background: radial-gradient(circle at 70% 35%, #7c1414 0%, #4a0808 55%, #1a0505 100%)"
    >
      <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 bg-repeat opacity-15"
        style="background-image: url('/img/fondo-birria.jpg'); background-size: 240px auto"
      />
      <div class="relative mx-auto max-w-6xl px-4 py-16 sm:py-24">
        <div class="grid gap-10 lg:grid-cols-[1.15fr_0.85fr] lg:items-center">
          <div class="max-w-2xl space-y-6">
            <span class="inline-block rounded-full border border-amber-400/40 bg-birria-guinda/80 px-3.5 py-1 text-xs font-bold uppercase tracking-wider text-amber-200">
              Cocción lenta · Receta de casa
            </span>
            <h1 class="text-4xl font-black leading-tight tracking-tight text-amber-50 sm:text-6xl">
              Birria tradicional, quesabirrias doradas y consomé bien caliente.
            </h1>
            <p class="text-base text-amber-100/85 sm:text-lg">
              Preparada con chiles seleccionados y especias aromáticas. Consulta nuestros menús vigentes, promociones y pide directo por WhatsApp.
            </p>
            <div class="flex flex-wrap gap-3">
              <a href="#menus" class="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-6 py-3.5 text-sm font-extrabold text-stone-950 hover:bg-amber-400 transition">
                <UtensilsCrossed class="h-4 w-4 shrink-0" />
                <span>Ver Menús</span>
              </a>
              <a
                v-if="catalogo.promociones.length"
                href="#promociones"
                class="inline-flex items-center gap-2 rounded-xl border border-amber-400/50 bg-birria-guinda/70 px-6 py-3.5 text-sm font-bold text-amber-100 hover:bg-birria-guinda transition"
              >
                <Tag class="h-4 w-4 shrink-0" />
                <span>Ver Promociones</span>
              </a>
            </div>
            <div class="grid grid-cols-3 gap-2 pt-4 text-xs text-amber-200/90 sm:max-w-md sm:gap-3">
              <div class="rounded-xl border border-amber-500/20 bg-stone-950/60 p-2.5 sm:p-3">
                <p class="flex flex-col gap-1 font-bold text-amber-300 sm:flex-row sm:items-center sm:gap-1.5">
                  <Beef class="h-4 w-4 shrink-0" />
                  <span>100% Res</span>
                </p>
                <p class="mt-0.5 text-[11px] text-amber-100/70">Adobo casero</p>
              </div>
              <div class="rounded-xl border border-amber-500/20 bg-stone-950/60 p-2.5 sm:p-3">
                <p class="flex flex-col gap-1 font-bold text-amber-300 sm:flex-row sm:items-center sm:gap-1.5">
                  <Flame class="h-4 w-4 shrink-0" />
                  <span>Al Comal</span>
                </p>
                <p class="mt-0.5 text-[11px] text-amber-100/70">Dorado al momento</p>
              </div>
              <div class="rounded-xl border border-amber-500/20 bg-stone-950/60 p-2.5 sm:p-3">
                <p class="flex flex-col gap-1 font-bold text-amber-300 sm:flex-row sm:items-center sm:gap-1.5">
                  <ShoppingBag class="h-4 w-4 shrink-0" />
                  <span>Para Llevar</span>
                </p>
                <p class="mt-0.5 text-[11px] text-amber-100/70">WhatsApp o local</p>
              </div>
            </div>
          </div>

          <div class="flex justify-center lg:justify-end">
            <div class="relative flex items-center justify-center">
              <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-6 -z-10 rounded-full bg-amber-500/20 blur-3xl"
              />
              <img
                src="/img/logo-birria-flotante.webp"
                alt="Birriería El Muñeco"
                class="w-64 sm:w-80 lg:w-96 mx-auto h-auto object-contain transition-transform duration-500 hover:scale-[1.02] filter-[drop-shadow(0_22px_28px_rgba(0,0,0,0.75))_drop-shadow(0_0_24px_rgba(245,158,11,0.22))]"
              />
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Menús Dinámicos Expandibles -->
    <section id="menus" class="mx-auto max-w-6xl px-4 py-16 space-y-8">
      <div class="space-y-2">
        <p class="text-xs font-bold uppercase tracking-widest text-amber-400">Carta actualizada en tiempo real</p>
        <h2 class="text-3xl font-black text-amber-50">Nuestros Menús</h2>
        <p class="text-sm text-amber-100/75">
          Expande cada menú para ver sus horarios y platillos. Haz clic en cualquier producto para ver su descripción completa y galería de fotos.
        </p>
      </div>

      <div v-if="loading" class="rounded-2xl border border-stone-800 bg-stone-900/60 p-8 text-center text-sm text-stone-400">
        Cargando menús vigentes...
      </div>
      <div v-else-if="error" class="rounded-2xl border border-amber-700/60 bg-amber-950/40 p-6 text-sm text-amber-200">
        {{ error }}
      </div>

      <div v-else class="space-y-4">
        <div
          v-for="menu in catalogo.menus"
          :key="menu.id"
          class="overflow-hidden rounded-2xl border border-amber-500/25 bg-stone-950/80"
        >
          <button
            type="button"
            class="flex w-full flex-wrap items-center justify-between gap-4 px-5 py-4 text-left hover:bg-birria-guinda/30 transition cursor-pointer"
            @click="toggleMenu(menu.id)"
          >
            <div class="space-y-1">
              <div class="flex items-center gap-2.5">
                <h3 class="text-lg font-extrabold text-amber-50">{{ menu.nombre }}</h3>
                <span class="rounded-full bg-birria-guinda px-2.5 py-0.5 text-[11px] font-bold text-amber-200">
                  {{ menu.productos.length }} platillos
                </span>
              </div>
              <p v-if="menu.descripcion" class="text-xs text-amber-100/75">{{ menu.descripcion }}</p>
              <div v-if="menu.horarios.length" class="flex flex-wrap gap-2 pt-1">
                <span
                  v-for="h in menu.horarios"
                  :key="h.id"
                  class="inline-flex items-center gap-1 rounded-lg border border-amber-500/30 bg-stone-900 px-2.5 py-0.5 text-[11px] font-semibold text-amber-300"
                >
                  <Clock class="h-3 w-3 shrink-0" />
                  <span>{{ formatearDias(h.dias) }} · {{ h.hora_inicio }}–{{ h.hora_fin }}</span>
                </span>
              </div>
            </div>
            <span class="inline-flex items-center gap-1 text-sm font-bold text-amber-400">
              <span>{{ menusAbiertos[menu.id] ? 'Ocultar' : 'Explorar' }}</span>
              <ChevronUp v-if="menusAbiertos[menu.id]" class="h-4 w-4" />
              <ChevronDown v-else class="h-4 w-4" />
            </span>
          </button>

          <div v-if="menusAbiertos[menu.id]" class="border-t border-amber-500/15 p-5">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <article
                v-for="prod in menu.productos"
                :key="prod.id"
                class="group flex flex-col overflow-hidden rounded-2xl border border-stone-800 bg-stone-900/90 hover:border-amber-400/60 transition cursor-pointer"
                @click="abrirDetalle(prod)"
              >
                <div class="relative h-44 w-full overflow-hidden bg-stone-950">
                  <img
                    :src="imagenFallbackProducto(prod)"
                    :alt="prod.imagen_principal?.texto_alternativo || prod.nombre"
                    loading="lazy"
                    class="h-full w-full object-cover group-hover:scale-105 transition duration-300"
                  />
                  <span
                    v-if="prod.imagenes.length > 1"
                    class="absolute bottom-2 right-2 inline-flex items-center gap-1 rounded-full bg-black/75 px-2.5 py-0.5 text-[11px] font-bold text-amber-200"
                  >
                    <Images class="h-3 w-3 shrink-0" />
                    <span>{{ prod.imagenes.length }} fotos</span>
                  </span>
                </div>
                <div class="flex flex-1 flex-col justify-between p-4 space-y-2">
                  <div>
                    <div class="flex items-start justify-between gap-2">
                      <h4 class="text-sm font-extrabold text-amber-50">{{ prod.nombre }}</h4>
                      <span class="shrink-0 text-base font-black tabular-nums text-amber-400">${{ prod.precio_mxn }}</span>
                    </div>
                    <p v-if="prod.descripcion" class="mt-1 line-clamp-2 text-xs text-stone-300">
                      {{ prod.descripcion }}
                    </p>
                  </div>
                  <div class="flex items-center justify-between gap-2 pt-1">
                    <p class="inline-flex items-center gap-1 text-[11px] font-semibold text-amber-300/90">
                      <span>Ver detalle</span>
                      <ArrowRight class="h-3 w-3" />
                    </p>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-lg bg-amber-500/20 border border-amber-400/50 px-2.5 py-1 text-[11px] font-extrabold text-amber-200 hover:bg-amber-500/30 cursor-pointer"
                      @click.stop="agregarAlCarrito(prod)"
                    >
                      <Plus class="h-3 w-3" />
                      <span>Agregar</span>
                    </button>
                  </div>
                </div>
              </article>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Sección de Promociones -->
    <section v-if="catalogo.promociones.length > 0" id="promociones" class="border-y border-amber-500/20 bg-birria-guinda-dark/50">
      <div class="mx-auto max-w-6xl px-4 py-16 space-y-6">
        <div class="space-y-1">
          <p class="text-xs font-bold uppercase tracking-widest text-amber-400">Paquetes y Combos</p>
          <h2 class="text-3xl font-black text-amber-50">Promociones Vigentes</h2>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <article
            v-for="promo in catalogo.promociones"
            :key="promo.id"
            class="flex flex-col justify-between rounded-2xl border border-amber-400/40 bg-stone-950/90 p-5 hover:border-amber-300 transition cursor-pointer"
            @click="abrirDetalle(promo)"
          >
            <div class="space-y-2">
              <div class="flex items-start justify-between gap-2">
                <span class="rounded-full bg-amber-500/20 px-2.5 py-0.5 text-[10px] font-bold uppercase text-amber-300">
                  Promoción
                </span>
                <span class="text-xl font-black tabular-nums text-amber-400">${{ promo.precio_mxn }}</span>
              </div>
              <h3 class="text-base font-extrabold text-amber-50">{{ promo.nombre }}</h3>
              <p v-if="promo.descripcion" class="text-xs text-stone-300">{{ promo.descripcion }}</p>
              <ul v-if="promo.combo_items.length" class="space-y-0.5 pt-1 text-xs text-amber-100/80">
                <li v-for="ci in promo.combo_items" :key="ci.nombre">· {{ ci.cantidad }}x {{ ci.nombre }}</li>
              </ul>
              <ul v-if="promo.combo_grupos.length" class="space-y-0.5 pt-1 text-xs text-amber-100/80">
                <li v-for="cg in promo.combo_grupos" :key="cg.nombre">· {{ cg.nombre }}</li>
              </ul>
            </div>
            <div class="mt-4 flex items-center justify-between border-t border-stone-800 pt-3 text-[11px] text-amber-300">
              <span>{{ promo.menus?.join(' · ') }}</span>
              <span class="inline-flex items-center gap-1 font-bold">
                <span>Ver detalle</span>
                <ArrowRight class="h-3 w-3" />
              </span>
            </div>
          </article>
        </div>
      </div>
    </section>

    <!-- El Ritual / Nuestra Birria -->
    <section id="ritual" class="mx-auto max-w-6xl px-4 py-16">
      <div class="grid gap-8 md:grid-cols-2 items-center">
        <div class="space-y-4">
          <p class="text-xs font-bold uppercase tracking-widest text-amber-400">Nuestra Birria</p>
          <h2 class="text-3xl font-black text-amber-50">Sabor casero que se sirve bien caliente</h2>
          <p class="text-sm leading-relaxed text-amber-100/80">
            Cada olla se prepara a fuego lento con chiles secos tatemados y especias tradicionales. Ya sea en taco suave, quesabirria dorada al comal o consomé recién servido, cuidamos cada porción para que disfrutes el auténtico sazón de Birriería El Muñeco.
          </p>
        </div>
        <img src="/img/quesabirria.webp?v=2" alt="Quesabirrias doradas al comal" class="h-72 w-full rounded-2xl object-cover ring-1 ring-amber-400/30" />
      </div>
    </section>

    <!-- Ubicación y Contacto -->
    <section id="ubicacion" class="border-t border-amber-500/20 bg-stone-950/90">
      <div class="mx-auto grid max-w-6xl gap-8 px-4 py-16 md:grid-cols-2 items-center">
        <div class="space-y-4">
          <p class="text-xs font-bold uppercase tracking-widest text-amber-400">Visítanos o pide para llevar</p>
          <h2 class="text-3xl font-black text-amber-50">Ubicación y Pedidos</h2>
          <p class="text-sm text-stone-300">
            Haz tu pedido anticipado por WhatsApp para recoger sin filas o ven a disfrutar en el local.
          </p>
          <div class="space-y-2 text-sm">
            <p v-if="contacto.telefonoHref" class="flex items-center gap-2">
              <Phone class="h-4 w-4 shrink-0 text-amber-300" />
              <span><strong class="text-amber-300">Teléfono:</strong> <a :href="contacto.telefonoHref" class="underline">{{ contacto.telefonoVisible }}</a></span>
            </p>
            <p v-if="contacto.whatsappNegocio" class="flex items-center gap-2">
              <MessageCircle class="h-4 w-4 shrink-0 text-amber-300" />
              <span><strong class="text-amber-300">WhatsApp del negocio:</strong> <a :href="enlaceWhatsapp(contacto.whatsappNegocio)" target="_blank" rel="noopener" class="underline">Escríbenos</a></span>
            </p>
            <p v-if="contacto.correo" class="flex items-center gap-2">
              <Mail class="h-4 w-4 shrink-0 text-amber-300" />
              <span><strong class="text-amber-300">Correo:</strong> <a :href="`mailto:${contacto.correo}`" class="underline">{{ contacto.correo }}</a></span>
            </p>
            <div v-if="contacto.facebookUrl || contacto.instagramUrl" class="flex flex-wrap items-center gap-2.5 pt-2">
              <a
                v-if="contacto.facebookUrl"
                :href="contacto.facebookUrl"
                target="_blank"
                rel="noopener noreferrer"
                aria-label="Facebook de Birriería El Muñeco"
                title="Facebook"
                class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-amber-500/30 bg-stone-900 text-amber-300 transition hover:border-amber-400 hover:bg-stone-800 hover:text-amber-200"
              >
                <svg class="h-4.5 w-4.5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
                </svg>
              </a>
              <a
                v-if="contacto.instagramUrl"
                :href="contacto.instagramUrl"
                target="_blank"
                rel="noopener noreferrer"
                aria-label="Instagram de Birriería El Muñeco"
                title="Instagram"
                class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-amber-500/30 bg-stone-900 text-amber-300 transition hover:border-amber-400 hover:bg-stone-800 hover:text-amber-200"
              >
                <svg class="h-4.5 w-4.5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z" />
                </svg>
              </a>
            </div>
          </div>
          <button
            v-if="contacto.bot && pedidosCerradosHoy"
            type="button"
            disabled
            title="Sin servicio disponible por hoy"
            class="inline-flex items-center gap-2 rounded-xl bg-stone-700 px-6 py-3 text-sm font-extrabold text-stone-300 opacity-60 cursor-not-allowed"
          >
            <MessageCircle class="h-4 w-4 shrink-0" />
            <span>Enviar WhatsApp</span>
          </button>
          <a
            v-else-if="contacto.bot"
            :href="whatsappUrl(`Hola ${negocioNombre}, quiero hacer un pedido.`)"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center gap-2 rounded-xl bg-[#25D366] px-6 py-3 text-sm font-extrabold text-stone-950 hover:brightness-110 transition"
          >
            <MessageCircle class="h-4 w-4 shrink-0" />
            <span>Enviar WhatsApp</span>
          </a>
        </div>

        <iframe
          :title="`Ubicación ${negocioNombre}`"
          :src="mapsEmbedUrl"
          class="h-72 w-full rounded-2xl border border-amber-500/30"
          loading="lazy"
          referrerpolicy="no-referrer-when-downgrade"
        />
      </div>
    </section>

    <!-- Sección En Facebook (Feed Nativo Meta Graph API) -->
    <section v-if="facebookPosts.length > 0" id="facebook" class="border-t border-amber-500/20 bg-birria-guinda-dark/35">
      <div class="mx-auto max-w-6xl px-4 py-16 space-y-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
          <div class="space-y-1">
            <p class="text-xs font-bold uppercase tracking-widest text-amber-400">Desde nuestra página oficial</p>
            <h2 class="text-3xl font-black text-amber-50">En Facebook</h2>
          </div>

          <div class="flex flex-wrap items-center gap-2.5">
            <a
              v-if="contacto.facebookUrl"
              :href="contacto.facebookUrl"
              target="_blank"
              rel="noopener noreferrer"
              class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-extrabold text-stone-950 hover:bg-amber-400 transition"
            >
              <ExternalLink class="h-3.5 w-3.5 shrink-0" />
              <span>Seguir en Facebook</span>
            </a>
            <a
              v-if="contacto.facebookReviewsUrl"
              :href="contacto.facebookReviewsUrl"
              target="_blank"
              rel="noopener noreferrer"
              class="inline-flex items-center gap-1.5 rounded-xl border border-amber-400/50 bg-birria-guinda/70 px-4 py-2 text-xs font-bold text-amber-100 hover:bg-birria-guinda transition"
            >
              <Star class="h-3.5 w-3.5 shrink-0 text-amber-300" />
              <span>Déjanos una reseña</span>
            </a>
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-900/90 px-4 py-2 text-xs font-bold text-amber-100 hover:border-amber-400/50 transition cursor-pointer"
              @click="onCompartirPagina"
            >
              <Share2 class="h-3.5 w-3.5 shrink-0 text-amber-300" />
              <span>Compartir</span>
            </button>
          </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <article
            v-for="post in facebookPosts"
            :key="post.id"
            class="flex flex-col overflow-hidden rounded-2xl border border-amber-500/20 bg-stone-950/90 hover:border-amber-400/50 transition"
          >
            <div v-if="post.imagen_url" class="h-48 w-full overflow-hidden bg-stone-900">
              <img
                :src="post.imagen_url"
                alt="Publicación de Birriería El Muñeco en Facebook"
                loading="lazy"
                class="h-full w-full object-cover"
              />
            </div>
            <div class="flex flex-1 flex-col justify-between p-4 space-y-3">
              <div class="space-y-2">
                <p v-if="post.creado_en" class="text-[11px] font-semibold uppercase tracking-wide text-amber-300/80">
                  {{ formatearFechaRelativa(post.creado_en) }}
                </p>
                <p v-if="post.mensaje" class="line-clamp-4 whitespace-pre-line text-xs leading-relaxed text-stone-200">
                  {{ post.mensaje }}
                </p>
              </div>
              <div class="border-t border-stone-800 pt-3">
                <a
                  :href="post.permalink_url"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="inline-flex items-center gap-1.5 text-xs font-bold text-amber-300 hover:text-amber-200"
                >
                  <span>Ver / Comentar en Facebook</span>
                  <ExternalLink class="h-3.5 w-3.5 shrink-0" />
                </a>
              </div>
            </div>
          </article>
        </div>
      </div>
    </section>

    <footer class="border-t border-stone-900 py-6 text-center text-xs text-stone-500">
      <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-center gap-3 px-4">
        <span>© {{ new Date().getFullYear() }} Birriería El Muñeco · Todos los derechos reservados.</span>
        <template v-if="contacto.facebookUrl || contacto.instagramUrl">
          <span aria-hidden="true">·</span>
          <div class="inline-flex items-center gap-2">
            <a
              v-if="contacto.facebookUrl"
              :href="contacto.facebookUrl"
              target="_blank"
              rel="noopener noreferrer"
              aria-label="Facebook de Birriería El Muñeco"
              title="Facebook"
              class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-stone-800 bg-stone-900/70 text-stone-400 transition hover:border-amber-500/40 hover:text-amber-300"
            >
              <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
              </svg>
            </a>
            <a
              v-if="contacto.instagramUrl"
              :href="contacto.instagramUrl"
              target="_blank"
              rel="noopener noreferrer"
              aria-label="Instagram de Birriería El Muñeco"
              title="Instagram"
              class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-stone-800 bg-stone-900/70 text-stone-400 transition hover:border-amber-500/40 hover:text-amber-300"
            >
              <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z" />
              </svg>
            </a>
          </div>
        </template>
        <span aria-hidden="true">·</span>
        <button
          type="button"
          class="underline decoration-stone-700 underline-offset-4 hover:text-amber-300 transition cursor-pointer"
          @click="avisoPrivacidadAbierto = true"
        >
          Aviso de Privacidad
        </button>
      </div>
    </footer>

    <!-- Modal de Aviso de Privacidad -->
    <div
      v-if="avisoPrivacidadAbierto"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm"
      role="dialog"
      aria-modal="true"
      aria-labelledby="titulo-aviso-privacidad"
      @click.self="avisoPrivacidadAbierto = false"
    >
      <div class="w-full max-w-xl rounded-2xl border border-amber-500/40 bg-stone-950 p-6 shadow-2xl space-y-4 text-left">
        <div class="flex items-start justify-between gap-4 border-b border-stone-800 pb-3">
          <div>
            <h3 id="titulo-aviso-privacidad" class="text-lg font-black text-amber-100">Aviso de Privacidad</h3>
            <p class="text-xs text-stone-400">{{ negocioNombre }} · Cuautla, Morelos</p>
          </div>
          <button
            type="button"
            aria-label="Cerrar aviso de privacidad"
            class="inline-flex items-center gap-1 rounded-full bg-stone-900 px-3 py-1 text-xs font-bold text-amber-100 hover:bg-stone-800 cursor-pointer"
            @click="avisoPrivacidadAbierto = false"
          >
            <X class="h-3.5 w-3.5" />
            <span>Cerrar</span>
          </button>
        </div>
        <div class="space-y-3 text-xs leading-relaxed text-stone-300">
          <p>
            Los datos que compartas al realizar un pedido por WhatsApp o en sucursal (nombre, teléfono, dirección o ubicación de entrega y comprobantes de pago) se utilizan exclusivamente para procesar tu orden, calcular la tarifa de envío y notificarte el estado de tu pedido.
          </p>
          <p>
            <strong class="text-amber-200">Asistente automatizado en WhatsApp:</strong> para comprender pedidos escritos en lenguaje natural, los mensajes de texto enviados al bot pueden procesarse de forma automatizada mediante un proveedor externo de inteligencia artificial con política de cero retención y sin entrenamiento de modelos con tus datos. En todo momento puedes solicitar atención humana directa.
          </p>
          <p>
            No vendemos ni compartimos tu información con terceros ajenos a la operación del pedido. Para dudas o solicitud de eliminación de datos contáctanos en
            <a v-if="contacto.correo" :href="`mailto:${contacto.correo}`" class="text-amber-300 underline">{{ contacto.correo }}</a>
            <span v-else class="text-amber-300">nuestro correo de contacto oficial</span>.
          </p>
        </div>
      </div>
    </div>

    <!-- Modal de Detalle y Galería de Producto -->
    <div
      v-if="productoDetalle"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm"
      @click.self="productoDetalle = null"
    >
      <div class="w-full max-w-2xl overflow-hidden rounded-2xl border border-amber-500/40 bg-stone-950 shadow-2xl">
        <div class="relative h-72 w-full bg-stone-900">
          <img
            :src="imagenActivaUrl"
            :alt="productoDetalle.nombre"
            class="h-full w-full object-cover"
          />
          <button
            type="button"
            class="absolute right-3 top-3 inline-flex items-center gap-1 rounded-full bg-black/75 px-3 py-1 text-xs font-bold text-amber-100 hover:bg-black cursor-pointer"
            @click="productoDetalle = null"
          >
            <X class="h-3.5 w-3.5" />
            <span>Cerrar</span>
          </button>
        </div>

        <!-- Miniaturas de galería cuando el producto tiene múltiples imágenes -->
        <div v-if="productoDetalle.imagenes.length > 1" class="flex gap-2 overflow-x-auto border-b border-stone-800 bg-stone-900/70 p-3">
          <button
            v-for="img in productoDetalle.imagenes"
            :key="img.id"
            type="button"
            class="h-16 w-20 shrink-0 overflow-hidden rounded-lg border-2 cursor-pointer transition"
            :class="imagenActivaUrl === img.url ? 'border-amber-400' : 'border-transparent opacity-70 hover:opacity-100'"
            @click="imagenActivaUrl = img.url"
          >
            <img :src="img.url" :alt="img.texto_alternativo || productoDetalle.nombre" class="h-full w-full object-cover" />
          </button>
        </div>

        <div class="p-6 space-y-4">
          <div class="flex items-start justify-between gap-4">
            <div>
              <h3 class="text-xl font-black text-amber-50">{{ productoDetalle.nombre }}</h3>
              <p v-if="productoDetalle.categorias.length" class="text-xs text-amber-300/80">
                {{ productoDetalle.categorias.map((c) => c.nombre).join(' · ') }}
              </p>
            </div>
            <span class="text-2xl font-black tabular-nums text-amber-400">${{ productoDetalle.precio_mxn }} MXN</span>
          </div>

          <p class="text-sm leading-relaxed text-stone-300">
            {{ productoDetalle.descripcion || 'Preparado al momento con ingredientes frescos y el sazón tradicional de Birriería El Muñeco.' }}
          </p>

          <div v-if="productoDetalle.combo_items.length || productoDetalle.combo_grupos.length" class="rounded-xl border border-stone-800 bg-stone-900/70 p-3 text-xs text-amber-100/90 space-y-1">
            <p class="font-bold text-amber-300">Incluye:</p>
            <p v-for="ci in productoDetalle.combo_items" :key="ci.nombre">· {{ ci.cantidad }}x {{ ci.nombre }}</p>
            <p v-for="cg in productoDetalle.combo_grupos" :key="cg.nombre">· {{ cg.nombre }}</p>
          </div>

          <div v-if="productoDetalle.modificadores.length" class="text-xs text-stone-400">
            Extras disponibles: {{ productoDetalle.modificadores.map((m) => `${m.nombre} (+$${m.precio_extra_mxn})`).join(', ') }}
          </div>

          <div class="flex justify-end gap-3 pt-2">
            <button
              type="button"
              class="rounded-xl border border-stone-700 px-4 py-2.5 text-xs font-semibold text-stone-300 cursor-pointer"
              @click="productoDetalle = null"
            >
              Volver al menú
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1 rounded-xl border border-amber-500/60 bg-amber-950/60 px-4 py-2.5 text-xs font-extrabold text-amber-200 hover:bg-amber-900/60 cursor-pointer"
              @click="agregarAlCarrito(productoDetalle); productoDetalle = null"
            >
              <Plus class="h-3.5 w-3.5" />
              <span>Agregar al pedido</span>
            </button>
            <button
              v-if="contacto.bot && pedidosCerradosHoy"
              type="button"
              disabled
              title="Sin servicio disponible por hoy"
              class="inline-flex items-center gap-1.5 rounded-xl bg-stone-700 px-5 py-2.5 text-xs font-extrabold text-stone-300 opacity-60 cursor-not-allowed"
            >
              <MessageCircle class="h-4 w-4 shrink-0" />
              <span>Pedir por WhatsApp</span>
            </button>
            <a
              v-else-if="contacto.bot"
              :href="whatsappUrl(`Pedido: 1x ${productoDetalle.nombre}`)"
              target="_blank"
              rel="noopener"
              class="inline-flex items-center gap-1.5 rounded-xl bg-[#25D366] px-5 py-2.5 text-xs font-extrabold text-stone-950 hover:brightness-110"
            >
              <MessageCircle class="h-4 w-4 shrink-0" />
              <span>Pedir por WhatsApp</span>
            </a>
          </div>
        </div>
      </div>
    </div>

    <!-- Barra flotante Mini-Carrito hacia WhatsApp -->
    <div v-if="totalItemsCarrito > 0" class="fixed bottom-4 left-4 right-4 z-40 mx-auto max-w-2xl">
      <div class="rounded-2xl border border-emerald-500/50 bg-stone-950/95 p-3 shadow-2xl backdrop-blur space-y-3">
        <div v-if="carritoAbierto" class="max-h-52 overflow-y-auto space-y-2 border-b border-stone-800 pb-2 text-xs">
          <div v-for="item in carrito" :key="item.id" class="flex items-center justify-between gap-2">
            <span class="font-semibold text-amber-50">{{ item.nombre }}</span>
            <div class="flex items-center gap-2">
              <button
                type="button"
                aria-label="Disminuir cantidad"
                class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-stone-700 bg-stone-900 font-bold text-stone-200 cursor-pointer"
                @click="cambiarCantidadCarrito(item.id, -1)"
              >
                <Minus class="h-3.5 w-3.5 shrink-0" />
              </button>
              <span class="w-5 text-center font-bold tabular-nums">{{ item.cantidad }}</span>
              <button
                type="button"
                aria-label="Aumentar cantidad"
                class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-stone-700 bg-stone-900 font-bold text-stone-200 cursor-pointer"
                @click="cambiarCantidadCarrito(item.id, 1)"
              >
                <Plus class="h-3.5 w-3.5 shrink-0" />
              </button>
              <span class="w-16 text-right tabular-nums text-amber-300">${{ (Number(item.precio_mxn) * item.cantidad).toFixed(2) }}</span>
            </div>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
          <button
            type="button"
            class="inline-flex items-center gap-2 text-left text-xs text-amber-100 cursor-pointer"
            @click="carritoAbierto = !carritoAbierto"
          >
            <span class="inline-flex items-center gap-1 font-extrabold text-emerald-300">
              <ShoppingBag class="h-4 w-4" />
              <span>{{ totalItemsCarrito }} producto{{ totalItemsCarrito === 1 ? '' : 's' }}</span>
            </span>
            <span class="font-black tabular-nums text-amber-300">${{ totalPesosCarrito.toFixed(2) }} MXN</span>
            <span class="inline-flex items-center gap-0.5 text-[11px] text-stone-400">
              <span>{{ carritoAbierto ? 'Ocultar' : 'Ver detalle' }}</span>
              <ChevronDown v-if="carritoAbierto" class="h-3 w-3" />
              <ChevronUp v-else class="h-3 w-3" />
            </span>
          </button>
          <button
            v-if="contacto.bot && pedidosCerradosHoy"
            type="button"
            disabled
            title="Sin servicio disponible por hoy"
            class="inline-flex items-center gap-1.5 rounded-xl bg-stone-700 px-4 py-2 text-xs font-extrabold text-stone-300 opacity-60 cursor-not-allowed"
          >
            <MessageCircle class="h-4 w-4 shrink-0" />
            <span>Enviar pedido por WhatsApp</span>
            <ArrowRight class="h-3.5 w-3.5" />
          </button>
          <a
            v-else-if="contacto.bot"
            :href="whatsappCarritoUrl()"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center gap-1.5 rounded-xl bg-[#25D366] px-4 py-2 text-xs font-extrabold text-stone-950 hover:brightness-110 transition"
          >
            <MessageCircle class="h-4 w-4 shrink-0" />
            <span>Enviar pedido por WhatsApp</span>
            <ArrowRight class="h-3.5 w-3.5" />
          </a>
        </div>
      </div>
    </div>
  </div>
</template>
