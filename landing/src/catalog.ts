export interface PublicImagen {
  id: number
  url: string
  texto_alternativo: string
  es_principal: boolean
  orden_display: number
}

export interface PublicHorario {
  id: number
  nombre: string
  hora_inicio: string
  hora_fin: string
  dias: number[]
}

export interface PublicProducto {
  id: number
  sku: string | null
  nombre: string
  descripcion: string | null
  tipo: 'simple' | 'combo' | 'especial'
  precio_mxn: string
  categorias: Array<{ id: number; nombre: string }>
  modificadores: Array<{ id: number; nombre: string; precio_extra_mxn: string }>
  combo_items: Array<{ nombre: string; cantidad: number }>
  combo_grupos: Array<{
    nombre: string
    cantidad_requerida: number
    opciones: Array<{ nombre: string; precio_extra_mxn: string }>
  }>
  imagen_principal: PublicImagen | null
  imagenes: PublicImagen[]
  menus?: string[]
}

export interface PublicMenu {
  id: number
  nombre: string
  descripcion: string | null
  orden_display: number
  horarios: PublicHorario[]
  productos: PublicProducto[]
}

export interface PublicEstadoServicio {
  fecha: string
  tipo: 'cierre_anticipado' | 'cerrado' | 'horario_especial' | 'normal'
  acepta_pedidos: boolean
  motivo: string | null
  mensaje_publico: string | null
  hora_inicio: string | null
  hora_fin: string | null
}

export interface PublicCatalogoData {
  menus: PublicMenu[]
  promociones: PublicProducto[]
  catalogo_version?: number
  menu_vigente_ids?: number[]
  override_activo?: boolean
  configuracion?: Record<string, string>
  estado_servicio?: PublicEstadoServicio
}

export function resolverMenuInicialId(data: PublicCatalogoData): number | null {
  if (data.menu_vigente_ids && data.menu_vigente_ids.length > 0) {
    const vigente = data.menus.find((m) => data.menu_vigente_ids?.includes(m.id))
    if (vigente) return vigente.id
  }
  return data.menus[0]?.id ?? null
}

export function servicioCerradoHoy(estado?: PublicEstadoServicio): boolean {
  return estado ? !estado.acepta_pedidos : false
}

export function mensajeEstadoServicio(estado?: PublicEstadoServicio): string | null {
  if (!estado || estado.tipo === 'normal') return null
  if (estado.tipo === 'horario_especial') {
    if (estado.mensaje_publico) return estado.mensaje_publico
    if (estado.hora_inicio && estado.hora_fin) {
      return `Hoy operamos con horario especial de ${estado.hora_inicio} a ${estado.hora_fin}.`
    }
  }
  return estado.mensaje_publico ?? 'Por el momento ya no tenemos servicio disponible por hoy.'
}

const DIAS_CORTO: Record<number, string> = {
  1: 'Lun',
  2: 'Mar',
  3: 'Mié',
  4: 'Jue',
  5: 'Vie',
  6: 'Sáb',
  7: 'Dom',
}

export function formatearDias(dias: number[]): string {
  const sorted = [...dias].sort((a, b) => a - b)
  if (sorted.length === 0) return ''
  return sorted.map((d) => DIAS_CORTO[d] ?? String(d)).join(', ')
}

export function imagenFallbackProducto(producto: PublicProducto): string {
  if (producto.imagen_principal?.url) return producto.imagen_principal.url
  const nombre = producto.nombre.toLowerCase()
  if (nombre.includes('quesabirria')) return '/img/quesabirria.webp'
  if (nombre.includes('taco dorado') || nombre.includes('tacos dorados')) return '/img/tacos-dorados.webp'
  if (nombre.includes('taco')) return '/img/tacos.webp'
  if (nombre.includes('tostada')) return '/img/tostadas.webp'
  if (nombre.includes('pozole')) return '/img/pozole.webp'
  if (nombre.includes('molote')) return '/img/molotes.webp'
  if (nombre.includes('consom')) return '/img/consome-grande.jpg'
  if (nombre.includes('agua') || nombre.includes('refresco') || nombre.includes('café')) {
    return '/img/bebidas-aguas-frescas-refrescos.jpg'
  }
  if (nombre.includes('birria')) return '/img/birria.webp'
  return '/img/fondo-birria.jpg'
}

export async function cargarCatalogoPublico(): Promise<PublicCatalogoData> {
  const baseUrl = (import.meta.env.VITE_API_BASE_URL as string | undefined) ?? '/api/v1'
  const res = await fetch(`${baseUrl.replace(/\/$/, '')}/publico/catalogo`, {
    headers: { Accept: 'application/json' },
  })
  if (!res.ok) {
    throw new Error('No fue posible cargar el menú en este momento.')
  }
  const json = (await res.json()) as { data: PublicCatalogoData }
  return json.data
}
