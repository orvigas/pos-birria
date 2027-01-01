import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'
import { aDatosPlanos, posDb, type PendingSaleRecord } from '../db/dexie'
import { ApiTimeoutError, TIMEOUT_COBRO_MS, ApiError, apiFetch, apiFetchConditional } from '../services/api'
import { validarCuponPos, type CuponValidado } from '../services/marketing'
import type { TicketOrden } from '../services/printer'
import { useAuthStore } from './auth'
import { useCatalogoStore } from './catalogo'
import { useCajaStore } from './caja'

export interface CanalVenta {
  id: number
  codigo: string
  nombre: string
  requiere_mesa: boolean
}

export interface MesaPos {
  id: number
  codigo: string
  nombre: string
  capacidad: number | null
}

export interface MetodoPagoPos {
  id: number
  codigo: string
  nombre: string
  requiere_referencia: boolean
  es_efectivo: boolean
}

export interface MotivoCancelacionPos {
  id: number
  nombre: string
  reingresa_stock_default: boolean
}

export interface PosCatalogosPayload {
  canales_venta: CanalVenta[]
  mesas: MesaPos[]
  metodos_pago: MetodoPagoPos[]
  motivos_cancelacion: MotivoCancelacionPos[]
  estados_orden: Array<{ id: number; codigo: string; nombre: string }>
}

export interface CartItem {
  uid: string
  producto_id: number
  nombre: string
  menu_id: number | null
  menu_nombre?: string | null
  cantidad: number
  precio_unitario_mxn: string
  nombre_custom?: string
  precio_unitario_custom_mxn?: string
  modificador_ids: number[]
  modificadores_nombres: string[]
  opciones_combo: Array<{ grupo_id: number; producto_id: number; nombre: string; precio_extra_mxn: string }>
  notas?: string
}

export interface PagoInput {
  metodo_pago_id: number
  monto_mxn: string
  monto_recibido_mxn?: string
  propina_mxn?: string
  referencia?: string
}

export type EstadoOperativoOrden =
  | 'pendiente_validacion'
  | 'en_cocina'
  | 'lista'
  | 'en_reparto'
  | 'entregada'
  | 'cancelada'

export interface OrdenDetalle extends TicketOrden {
  id: number
  client_uuid: string
  turno_caja_id: number
  notas: string | null
  estado_operativo?: EstadoOperativoOrden
  expira_en?: string | null
  usuario: { id: number; nombre: string } | null
  cancelacion: {
    motivo_id: number
    motivo: string | null
    reingresa_stock: boolean
    detalle: string | null
    cancelado_en: string
  } | null
  contacto_whatsapp?: {
    tipo_entrega: 'RECOGER' | 'DOMICILIO' | 'COMER_AQUI'
    referencia_pago_esperada: string
    tiempo_estimado_min: number | null
    direccion_entrega?: string | null
    referencias_domicilio?: string | null
    maps_url?: string | null
    distancia_km?: string | null
  } | null
  comprobante_pago?: {
    id: number
    mime_type: string
    tamano_bytes: number
    estado: 'pendiente' | 'aprobado' | 'rechazado'
    motivo_rechazo: string | null
    hash_duplicado: boolean
    creado_en: string
    url: string
  } | null
  tiempo_espera_sugerido?: {
    min_minutos: number
    max_minutos: number
  } | null
  items: Array<{
    id: number
    producto_id: number
    nombre_snapshot: string
    cantidad: number
    precio_unitario_mxn: string
    subtotal_mxn: string
    estado: string
    notas?: string | null
    componentes: Array<{ componente_producto_id: number; nombre_snapshot: string; cantidad: number }>
    modificadores: Array<{ modificador_id: number; nombre_snapshot: string; precio_extra_mxn: string }>
  }>
}

/** El servidor exige referencia en los métodos con requiere_referencia. */
export function faltaReferencia(metodos: MetodoPagoPos[], metodoId: number | null, referencia: string): boolean {
  return referencia.trim() === '' && metodos.some((m) => m.id === metodoId && m.requiere_referencia)
}

export function pesosACentavos(valor: string | number): number {
  const num = typeof valor === 'number' ? valor : Number.parseFloat(valor || '0')
  if (!Number.isFinite(num)) return 0
  return Math.round(num * 100)
}

export function centavosAPesos(centavos: number): string {
  return (centavos / 100).toFixed(2)
}

export function calcularTotalCarritoCentavos(items: CartItem[], descuentoMxn = '0.00'): {
  subtotalCentavos: number
  descuentoCentavos: number
  totalCentavos: number
} {
  const subtotalCentavos = items.reduce((acc, item) => {
    const unitCents = pesosACentavos(item.precio_unitario_mxn)
    return acc + unitCents * item.cantidad
  }, 0)
  const descRaw = Math.max(0, pesosACentavos(descuentoMxn))
  const descuentoCentavos = Math.min(descRaw, subtotalCentavos)
  return {
    subtotalCentavos,
    descuentoCentavos,
    totalCentavos: subtotalCentavos - descuentoCentavos,
  }
}

const POS_CATALOGOS_KEY = 'pos-catalogos'
const REINTENTO_COLA_MS = 30_000
const BORRADOR_KEY = 'actual'
const SIN_CONEXION_AUTORIZACION = 'El precio libre y los descuentos requieren conexión para autorizarse.'
const NO_GUARDADA =
  'No se pudo guardar la venta en este equipo. El carrito se conserva; inténtalo de nuevo.'
const INTENTO_INCIERTO =
  'El intento anterior pudo haberse registrado. Revisa Órdenes antes de cobrar de nuevo.'

/** 4xx que no va a cambiar reintentando: sesión, timeout y límite de peticiones quedan fuera. */
function esRechazoDefinitivo(err: unknown): boolean {
  // Sin cuerpo de problema la respuesta no viene de la API (p. ej. un 404 del proxy)
  if (!(err instanceof ApiError) || !err.problem) return false
  if (err.errorCode === 'TURNO_NO_ABIERTO') return false // se sincroniza al abrir turno
  return err.status >= 400 && err.status < 500 && ![401, 408, 429].includes(err.status)
}

/** Sin una respuesta definitiva el servidor pudo haber guardado la venta. */
function esResultadoIncierto(err: unknown): boolean {
  return !(err instanceof ApiError) || err.status >= 500 || err.status === 408
}

export const useOrdenesStore = defineStore('ordenes', () => {
  const catalogos = ref<PosCatalogosPayload>({
    canales_venta: [],
    mesas: [],
    metodos_pago: [],
    motivos_cancelacion: [],
    estados_orden: [],
  })
  const catalogosEtag = ref<string | undefined>(undefined)

  const carrito = ref<CartItem[]>([])
  const canalVentaId = ref<number | null>(null)
  const mesaId = ref<number | null>(null)
  const referenciaCliente = ref('')
  const descuentoMxn = ref('0.00')
  const cuponCodigo = ref('')
  const cuponAplicado = ref<CuponValidado | null>(null)
  const cuponError = ref<string | null>(null)
  const validandoCupon = ref(false)
  const notas = ref('')
  /** PIN de supervisor: vive solo en memoria, nunca se guarda en IndexedDB. */
  const pinAutorizacion = ref('')
  /** Se conserva mientras dure el carrito para que un reintento no duplique la venta. */
  let carritoUuid: string | null = null
  /** Contenido (sin PIN) del intento que pudo registrarse y cuyo client_uuid sigue en uso. */
  let intentoIncierto: string | null = null

  const ordenes = ref<OrdenDetalle[]>([])
  const pendientes = ref<PendingSaleRecord[]>([])
  /** Ventas descartadas que quizá haya que recapturar; vive aquí para sobrevivir al cambio de pestaña. */
  const porRecapturar = ref<PendingSaleRecord[]>([])
  const loading = ref(false)
  const syncing = ref(false)
  const error = ref<string | null>(null)
  const ultimaOrden = ref<OrdenDetalle | null>(null)

  const totalesCarrito = computed(() => calcularTotalCarritoCentavos(carrito.value, descuentoMxn.value))
  const pendientesCount = computed(() => pendientes.value.length)
  const canalActual = computed(() => catalogos.value.canales_venta.find((c) => c.id === canalVentaId.value) ?? null)

  async function hidratarCatalogosPos(): Promise<void> {
    const cached = await posDb.catalog.get(POS_CATALOGOS_KEY)
    if (cached?.payload) {
      catalogos.value = cached.payload as PosCatalogosPayload
      catalogosEtag.value = cached.etag
      if (canalVentaId.value === null && catalogos.value.canales_venta.length > 0) {
        canalVentaId.value = catalogos.value.canales_venta[0]?.id ?? null
      }
    }
    await cargarPendientes()
    await restaurarBorrador()
  }

  async function cargarPendientes(): Promise<void> {
    pendientes.value = await posDb.pending_sales.toArray()
  }

  const auth = useAuthStore()

  const requiereAutorizacion = computed(
    () =>
      !auth.hasPermission('pos.ordenes.cancelar') &&
      (carrito.value.some((i) => i.precio_unitario_custom_mxn !== undefined) ||
        (!cuponAplicado.value && totalesCarrito.value.descuentoCentavos > 0)),
  )

  function olvidarIntento(): void {
    pinAutorizacion.value = ''
    // Tras un intento incierto, rearmar el carrito (aun igual) cuenta como contenido distinto.
    if (intentoIncierto === null) carritoUuid = null
    else intentoIncierto = ''
  }

  // Borrador: la venta en curso se copia a IndexedDB para sobrevivir a una recarga.
  let duenoId: number | null = null
  let turnoBorrador: number | null = null
  let hayBorrador = false
  let escritura: Promise<unknown> = Promise.resolve()

  /** Guarda (o borra) el borrador según el estado actual; las escrituras van en orden. */
  function persistirBorrador(): Promise<unknown> {
    if (carrito.value.length === 0 && intentoIncierto === null) {
      duenoId = null
      turnoBorrador = null
      if (!hayBorrador) return escritura
      hayBorrador = false
      escritura = escritura.then(() => posDb.cart_draft.delete(BORRADOR_KEY)).catch(() => undefined)
      return escritura
    }
    hayBorrador = true
    duenoId = auth.usuario?.id ?? duenoId
    turnoBorrador = useCajaStore().turnoActivo?.id ?? turnoBorrador
    const registro = aDatosPlanos({
      key: BORRADOR_KEY,
      usuarioId: duenoId,
      turnoId: turnoBorrador,
      carrito: carrito.value,
      canalVentaId: canalVentaId.value,
      mesaId: mesaId.value,
      referenciaCliente: referenciaCliente.value,
      descuentoMxn: descuentoMxn.value,
      notas: notas.value,
      cuponCodigo: cuponCodigo.value,
      cupon: cuponAplicado.value,
      clientUuid: carritoUuid,
      intentoIncierto,
    })
    escritura = escritura.then(() => posDb.cart_draft.put(registro)).catch(() => undefined)
    return escritura
  }

  function descartarVenta(): void {
    intentoIncierto = null
    carritoUuid = null
    limpiarCarrito()
    void persistirBorrador()
  }

  async function restaurarBorrador(): Promise<void> {
    const enCurso = () => carrito.value.length > 0 || intentoIncierto !== null
    if (enCurso() || !auth.usuario) return
    const borrador = await posDb.cart_draft.get(BORRADOR_KEY).catch(() => undefined)
    if (!borrador || enCurso()) return

    const turno = useCajaStore().turnoVerificado
    const turnoCerrado = turno !== undefined && borrador.turnoId !== null && borrador.turnoId !== turno
    if (borrador.usuarioId !== auth.usuario?.id || turnoCerrado) {
      await posDb.cart_draft.delete(BORRADOR_KEY).catch(() => undefined)
      return
    }

    hayBorrador = true
    duenoId = borrador.usuarioId
    turnoBorrador = borrador.turnoId
    carritoUuid = borrador.clientUuid
    intentoIncierto = borrador.intentoIncierto
    carrito.value = borrador.carrito as CartItem[]
    canalVentaId.value = borrador.canalVentaId
    mesaId.value = borrador.mesaId
    referenciaCliente.value = borrador.referenciaCliente
    descuentoMxn.value = borrador.descuentoMxn
    notas.value = borrador.notas
    cuponCodigo.value = borrador.cuponCodigo
    cuponAplicado.value = borrador.cupon as CuponValidado | null

    if (cuponAplicado.value && navigator.onLine) {
      // aplicarCupon deja el motivo en cuponError si ya no es válido
      await aplicarCupon(borrador.cuponCodigo).catch(() => undefined)
    }
  }

  watch(
    [carrito, canalVentaId, mesaId, referenciaCliente, descuentoMxn, notas, cuponAplicado],
    () => void persistirBorrador(),
    { deep: true },
  )

  watch(
    () => useCajaStore().turnoVerificado,
    (turno) => {
      if (turno !== undefined && turnoBorrador !== null && turno !== turnoBorrador) descartarVenta()
    },
  )

  watch(
    () => auth.usuario?.id,
    (id) => {
      if (id !== undefined && duenoId !== null && id !== duenoId) descartarVenta()
    },
  )

  // El PIN de supervisor no sobrevive a un cierre de sesión ni a un cambio de usuario.
  watch(
    () => auth.usuario?.id,
    () => {
      pinAutorizacion.value = ''
    },
    { flush: 'sync' },
  )

  async function sincronizarCatalogosPos(): Promise<void> {
    if (!auth.token) return
    try {
      const res = await apiFetchConditional<{ data: PosCatalogosPayload }>('/pos/catalogos', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        ifNoneMatch: catalogosEtag.value ?? null,
      })
      if (!res.notModified && res.data) {
        catalogos.value = res.data.data
        catalogosEtag.value = res.etag ?? undefined
        try {
          await posDb.catalog.put({
            key: POS_CATALOGOS_KEY,
            payload: res.data.data,
            etag: res.etag ?? undefined,
            updatedAt: new Date().toISOString(),
          })
        } catch {
          // IndexedDB no disponible en este entorno
        }
      }
      if (canalVentaId.value === null && catalogos.value.canales_venta.length > 0) {
        canalVentaId.value = catalogos.value.canales_venta[0]?.id ?? null
      }
    } catch {
      // Mantiene caché offline de Dexie
    }
  }

  const avisoPrecios = ref<string | null>(null)

  /**
   * La comanda guarda el precio del momento en que se agregó. Si el catálogo cambia, el
   * servidor rechazaría el cobro: se recalcula y se avisa antes de cobrar.
   */
  function actualizarPrecios(): void {
    const snapshot = useCatalogoStore().snapshot
    if (!snapshot || loading.value) return
    const cambiados: string[] = []
    for (const item of carrito.value) {
      if (item.precio_unitario_custom_mxn !== undefined) continue
      const producto = snapshot.productos.find((p) => p.id === item.producto_id)
      if (!producto) continue
      const enMenu = snapshot.menus.find((m) => m.id === item.menu_id)?.productos.find((p) => p.producto_id === item.producto_id)
      const mods = item.modificador_ids.map((id) => snapshot.modificadores.find((m) => m.id === id))
      const opciones = item.opciones_combo.map((sel) =>
        producto.combo_grupos.find((g) => g.id === sel.grupo_id)?.opciones.find((o) => o.producto_id === sel.producto_id),
      )
      // Si algo ya no existe no se adivina: el servidor dirá qué falla
      if (mods.some((m) => !m) || opciones.some((o) => !o)) continue

      const centavos = [
        enMenu?.precio_menu_mxn ?? producto.precio_base_mxn,
        ...mods.map((m) => m!.precio_extra_mxn),
        ...opciones.map((o) => o!.precio_extra_mxn),
      ].reduce((suma, precio) => suma + pesosACentavos(precio), 0)
      if (centavos === pesosACentavos(item.precio_unitario_mxn)) continue

      item.precio_unitario_mxn = centavosAPesos(centavos)
      item.opciones_combo.forEach((sel, i) => (sel.precio_extra_mxn = opciones[i]!.precio_extra_mxn))
      cambiados.push(item.nombre)
    }
    if (cambiados.length > 0) {
      avisoPrecios.value = `Cambió el precio de ${[...new Set(cambiados)].join(', ')}. Revisa el total antes de cobrar.`
    }
  }

  // También al agregar o recuperar líneas: una comanda guardada puede traer el precio anterior
  watch([() => useCatalogoStore().snapshot, () => carrito.value.length], actualizarPrecios)

  function agregarAlCarrito(item: Omit<CartItem, 'uid'>): void {
    const uid = `${item.producto_id}-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`
    carrito.value.push({ ...item, uid })
  }

  function actualizarCantidad(uid: string, delta: number): void {
    const idx = carrito.value.findIndex((i) => i.uid === uid)
    if (idx === -1) return
    const target = carrito.value[idx]
    if (!target) return
    const nueva = target.cantidad + delta
    if (nueva <= 0) {
      carrito.value.splice(idx, 1)
    } else {
      target.cantidad = nueva
    }

    if (carrito.value.length === 0) {
      quitarCupon()
      olvidarIntento()
      return
    }

    if (cuponAplicado.value !== null) {
      const minimoCentavos = pesosACentavos(cuponAplicado.value.consumo_minimo_mxn)
      if (totalesCarrito.value.subtotalCentavos < minimoCentavos) {
        const minTexto = cuponAplicado.value.consumo_minimo_mxn
        quitarCupon()
        cuponError.value = `El subtotal bajó del mínimo de $${minTexto} MXN. Cupón removido.`
      }
    }
  }

  function limpiarCarrito(): void {
    carrito.value = []
    mesaId.value = null
    referenciaCliente.value = ''
    descuentoMxn.value = '0.00'
    cuponCodigo.value = ''
    cuponAplicado.value = null
    cuponError.value = null
    notas.value = ''
    avisoPrecios.value = null
    olvidarIntento()
  }

  function quitarCupon(): void {
    cuponCodigo.value = ''
    cuponAplicado.value = null
    cuponError.value = null
  }

  async function aplicarCupon(codigoRaw: string): Promise<CuponValidado> {
    if (!navigator.onLine) {
      const msg = 'Los cupones requieren conexión a internet.'
      cuponError.value = msg
      throw new Error(msg)
    }
    if (!auth.token) {
      throw new Error('Sesión no iniciada.')
    }
    const codigo = codigoRaw.trim().toUpperCase()
    if (!codigo) {
      const msg = 'Ingresa un código de cupón.'
      cuponError.value = msg
      throw new Error(msg)
    }

    validandoCupon.value = true
    cuponError.value = null
    try {
      const subtotal = centavosAPesos(totalesCarrito.value.subtotalCentavos)
      const validado = await validarCuponPos(auth.token, codigo, subtotal, auth.terminal?.id ?? null)
      cuponCodigo.value = validado.codigo
      cuponAplicado.value = validado
      return validado
    } catch (err) {
      cuponAplicado.value = null
      cuponError.value = err instanceof Error ? err.message : 'No se pudo validar el cupón.'
      throw err
    } finally {
      validandoCupon.value = false
    }
  }

  async function enviarOrden(pagos?: PagoInput[]): Promise<{ encoladaOffline: boolean; orden: OrdenDetalle | null }> {
    if (carrito.value.length === 0 || canalVentaId.value === null) {
      error.value = 'Agrega al menos un producto y selecciona un canal de venta.'
      throw new Error(error.value)
    }

    loading.value = true
    error.value = null
    const conAutorizacion = requiereAutorizacion.value
    const pin = conAutorizacion ? pinAutorizacion.value : ''
    const { totalCentavos } = totalesCarrito.value

    const venta = {
      canal_venta_id: canalVentaId.value,
      mesa_id: canalActual.value?.requiere_mesa ? mesaId.value : null,
      referencia_cliente: referenciaCliente.value.trim() || null,
      descuento_mxn: centavosAPesos(totalesCarrito.value.descuentoCentavos),
      ...(cuponAplicado.value ? { cupon_codigo: cuponAplicado.value.codigo } : {}),
      notas: notas.value.trim() || null,
      items: carrito.value.map((i) => ({
        producto_id: i.producto_id,
        menu_id: i.menu_id,
        cantidad: i.cantidad,
        nombre_custom: i.nombre_custom,
        precio_unitario_custom_mxn: i.precio_unitario_custom_mxn,
        modificador_ids: i.modificador_ids,
        opciones_combo: i.opciones_combo.map((o) => ({ grupo_id: o.grupo_id, producto_id: o.producto_id })),
        notas: i.notas,
      })),
      ...(pagos && pagos.length > 0 ? { pagos } : {}),
    }
    const contenido = JSON.stringify(venta)

    if (intentoIncierto !== null && intentoIncierto !== contenido) {
      await cargarOrdenes(useCajaStore().turnoActivo?.id)
      intentoIncierto = null
      carritoUuid = null
      loading.value = false
      error.value = INTENTO_INCIERTO
      throw new Error(INTENTO_INCIERTO)
    }

    const clientUuid = (carritoUuid ??= crypto.randomUUID())
    // Copia plana: la misma que viaja a la API y la única que IndexedDB puede clonar
    const payload = { client_uuid: clientUuid, ...(JSON.parse(contenido) as typeof venta) }
    let enviado = false
    // El client_uuid debe estar en disco antes de que la venta pueda llegar al servidor
    await persistirBorrador()

    try {
      if (!navigator.onLine) {
        if (cuponAplicado.value) {
          throw new Error('Los cupones requieren conexión a internet. Quita el cupón para guardar offline.')
        }
        throw new TypeError('Offline')
      }
      enviado = true
      const res = await apiFetch<{ data: OrdenDetalle }>('/pos/ordenes', {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        idempotencyKey: clientUuid,
        timeoutMs: TIMEOUT_COBRO_MS,
        body: pin ? { ...payload, pin_autorizacion: pin } : payload,
      })
      ultimaOrden.value = res.data
      ordenes.value = [res.data, ...ordenes.value.filter((o) => o.id !== res.data.id)]
      intentoIncierto = null
      limpiarCarrito()
      if (pagos && pagos.length > 0) {
        void useCajaStore().cargarTurnoActivo()
      }
      return { encoladaOffline: false, orden: res.data }
    } catch (err) {
    // Si es fallo de red / offline, encolar en Dexie pending_sales (solo sin cupón)
      const sinRed = err instanceof TypeError || !navigator.onLine
      if (enviado && esResultadoIncierto(err)) {
        intentoIncierto = contenido
        await persistirBorrador()
      }
      // El servidor calculó otro total: los precios locales están atrasados
      if (err instanceof ApiError && (err.errorCode === 'PAGO_INSUFICIENTE' || err.errorCode === 'MONTO_PAGOS_DESCUADRADO')) {
        void useCatalogoStore().sincronizarCatalogo()
      }
      // Una venta que necesita supervisor no se encola: el PIN no puede guardarse.
      if (sinRed && conAutorizacion) {
        const causa = err instanceof ApiTimeoutError ? err.message : SIN_CONEXION_AUTORIZACION
        const mensaje = intentoIncierto === null ? causa : `${causa} ${INTENTO_INCIERTO}`
        error.value = mensaje
        throw new Error(mensaje)
      }
      if (sinRed && canalActual.value?.requiere_mesa && mesaId.value === null) {
        // El servidor rechaza este canal sin mesa: nada quedó registrado y no se debe encolar.
        intentoIncierto = null
        error.value = 'Elige una mesa para este canal antes de guardar la venta.'
        throw new Error(error.value)
      }
      if (sinRed && !cuponAplicado.value) {
        const record: PendingSaleRecord = {
          clientUuid,
          payload,
          createdAt: new Date().toISOString(),
          attempts: 0,
          totalCentavos,
        }
        try {
          await posDb.pending_sales.put(record)
        } catch {
          error.value = intentoIncierto === null ? NO_GUARDADA : `${NO_GUARDADA} ${INTENTO_INCIERTO}`
          throw new Error(error.value)
        }
        // La venta ya está guardada: que falle la relectura no la convierte en error
        pendientes.value = await posDb.pending_sales.toArray().catch(() => [...pendientes.value, record])
        intentoIncierto = null
        limpiarCarrito()
        return { encoladaOffline: true, orden: null }
      }
      if (err instanceof ApiTimeoutError) {
        // Solo llega aquí una venta con cupón, que no puede encolarse
        error.value = `${err.message} ${INTENTO_INCIERTO}`
        throw new Error(error.value)
      }
      error.value = err instanceof Error ? err.message : 'No se pudo registrar la orden.'
      throw err
    } finally {
      loading.value = false
    }
  }

  // Envío automático: reintenta la cola sin intervención mientras haya algo que pueda entrar.
  let temporizadorCola: ReturnType<typeof setTimeout> | null = null
  const sesionVencida = ref(false)

  /** Las rechazadas esperan una decisión y sin permiso la API las marcaría rechazadas. */
  function esEnviableSola(item: PendingSaleRecord): boolean {
    if (item.rechazada || !auth.hasPermission('pos.ordenes.crear')) return false
    const { pagos } = item.payload as { pagos?: unknown[] }
    return !pagos?.length || auth.hasPermission('pos.ordenes.cobrar')
  }

  const hayColaEnviable = computed(
    () => !!auth.token && !sesionVencida.value && pendientes.value.some(esEnviableSola),
  )

  function programarEnvio(): void {
    if (temporizadorCola !== null || !hayColaEnviable.value) return
    temporizadorCola = setTimeout(() => {
      temporizadorCola = null
      void enviarCola(esEnviableSola).finally(programarEnvio)
    }, REINTENTO_COLA_MS)
  }

  watch(hayColaEnviable, (hay) => {
    if (hay) return programarEnvio()
    if (temporizadorCola !== null) clearTimeout(temporizadorCola)
    temporizadorCola = null
  })
  watch(
    () => auth.token,
    () => {
      sesionVencida.value = false
    },
  )

  async function sincronizarAutomatico(): Promise<void> {
    await cargarPendientes().catch(() => undefined)
    if (hayColaEnviable.value) await enviarCola(esEnviableSola)
    programarEnvio()
  }

  /** Envío manual: incluye las rechazadas, que un supervisor puede autorizar. */
  function sincronizarPendientes(): Promise<number> {
    return enviarCola(() => true)
  }

  async function enviarCola(incluir: (item: PendingSaleRecord) => boolean): Promise<number> {
    if (syncing.value || !navigator.onLine) return 0
    syncing.value = true
    let sincronizadas = 0
    let huboCobro = false

    try {
      const cola = await posDb.pending_sales.toArray()
      for (const item of cola.filter(incluir)) {
        try {
          if (!(await posDb.pending_sales.get(item.clientUuid))) continue
          const res = await apiFetch<{ data: OrdenDetalle }>('/pos/ordenes', {
            method: 'POST',
            token: auth.token,
            terminalId: auth.terminal?.id ?? null,
            idempotencyKey: item.clientUuid,
            timeoutMs: TIMEOUT_COBRO_MS,
            body: item.payload,
          })
          await posDb.pending_sales.delete(item.clientUuid)
          ordenes.value = [res.data, ...ordenes.value.filter((o) => o.id !== res.data.id)]
          sincronizadas++
          huboCobro ||= !!(item.payload as { pagos?: unknown[] }).pagos?.length
        } catch (err) {
          if (err instanceof ApiError && err.status === 401) sesionVencida.value = true
          await posDb.pending_sales.update(item.clientUuid, {
            attempts: item.attempts + 1,
            lastError: err instanceof Error ? err.message : 'Error de sincronización',
            errorCode: err instanceof ApiError ? err.errorCode : null,
            rechazada: esRechazoDefinitivo(err),
          })
        }
      }
      pendientes.value = await posDb.pending_sales.toArray()
      if (huboCobro) void useCajaStore().cargarTurnoActivo()
      return sincronizadas
    } finally {
      syncing.value = false
    }
  }

  /** Solo borra la venta encolada cuando la API confirma el descarte o que la venta ya está registrada. */
  async function descartarPendiente(
    clientUuid: string,
    motivo: string,
    pin?: string,
  ): Promise<boolean | 'ya-registrada'> {
    error.value = null
    if (syncing.value) {
      error.value = 'Espera a que termine la sincronización antes de descartar.'
      return false
    }
    syncing.value = true

    try {
      const item = await posDb.pending_sales.get(clientUuid)
      if (!item) {
        pendientes.value = await posDb.pending_sales.toArray()
        error.value = 'La venta ya no está en la cola.'
        return false
      }
      const res = await apiFetch<{ data?: { client_uuid?: string } } | null>('/pos/ventas-offline/descartar', {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: {
          client_uuid: clientUuid,
          motivo,
          ...(pin ? { pin_autorizacion: pin } : {}),
          payload: item.payload,
          created_at: item.createdAt,
          total_centavos: item.totalCentavos ?? null,
          last_error: item.lastError?.slice(0, 1000) ?? null,
        },
      })
      if (res?.data?.client_uuid !== clientUuid) {
        throw new Error('El servidor no confirmó el descarte.')
      }
      porRecapturar.value.push(item)
      await posDb.pending_sales.delete(clientUuid)
      pendientes.value = await posDb.pending_sales.toArray()
      return true
    } catch (err) {
      if (err instanceof ApiError && err.errorCode === 'VENTA_YA_REGISTRADA') {
        await posDb.pending_sales.delete(clientUuid)
        pendientes.value = await posDb.pending_sales.toArray()
        return 'ya-registrada'
      }
      error.value = err instanceof Error ? err.message : 'No se pudo descartar la venta.'
      return false
    } finally {
      syncing.value = false
    }
  }

  function descartarAvisoRecaptura(clientUuid: string): void {
    porRecapturar.value = porRecapturar.value.filter((v) => v.clientUuid !== clientUuid)
  }

  function consultarOrdenes(qs: string) {
    return apiFetch<{ data: OrdenDetalle[]; meta?: { last_page: number } }>(`/pos/ordenes${qs}`, {
      token: auth.token,
      terminalId: auth.terminal?.id ?? null,
      timeoutMs: TIMEOUT_COBRO_MS,
    })
  }

  // Las órdenes sin terminar bloquean el cierre: deben verse aunque sean más viejas que la primera página.
  async function ordenesSinTerminar(turnoCajaId: number): Promise<OrdenDetalle[]> {
    const porEstado = await Promise.all(
      ['ABIERTA', 'EN_COCINA'].map(async (estado) => {
        const todas: OrdenDetalle[] = []
        let ultima = 1
        for (let pagina = 1; pagina <= ultima; pagina++) {
          const res = await consultarOrdenes(`?turno_caja_id=${turnoCajaId}&estado=${estado}&per_page=100&page=${pagina}`)
          todas.push(...res.data)
          ultima = res.meta?.last_page ?? 1
        }
        return todas
      }),
    )
    return porEstado.flat()
  }

  async function cargarOrdenes(turnoCajaId?: number): Promise<void> {
    loading.value = true
    error.value = null
    try {
      const qs = turnoCajaId ? `?turno_caja_id=${turnoCajaId}&per_page=50` : '?per_page=50'
      const [recientes, sinTerminar] = await Promise.all([
        consultarOrdenes(qs),
        turnoCajaId ? ordenesSinTerminar(turnoCajaId) : [],
      ])
      const vistas = new Set(recientes.data.map((o) => o.id))
      ordenes.value = [...recientes.data, ...sinTerminar.filter((o) => !vistas.has(o.id))]
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error cargando órdenes.'
    } finally {
      loading.value = false
    }
  }

  async function registrarPagos(ordenId: number, pagos: PagoInput[]): Promise<OrdenDetalle> {
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: OrdenDetalle }>(`/pos/ordenes/${ordenId}/pagos`, {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: { pagos },
        timeoutMs: TIMEOUT_COBRO_MS,
      })
      ultimaOrden.value = res.data
      ordenes.value = ordenes.value.map((o) => (o.id === res.data.id ? res.data : o))
      void useCajaStore().cargarTurnoActivo()
      return res.data
    } catch (err) {
      if (err instanceof ApiTimeoutError) {
        // El cobro pudo haber entrado: se muestra el estado real antes de dejar reintentar
        await cargarOrdenes(useCajaStore().turnoActivo?.id)
        error.value = `${err.message} Revisa el estado de la orden antes de cobrar de nuevo.`
        throw new Error(error.value)
      }
      error.value = err instanceof Error ? err.message : 'Error al cobrar la orden.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function cancelarOrden(
    ordenId: number,
    motivoId: number,
    pinAutorizacion: string,
    reingresaStock: boolean,
    detalle?: string,
  ): Promise<OrdenDetalle> {
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: OrdenDetalle }>(`/pos/ordenes/${ordenId}/cancelacion`, {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: {
          motivo_id: motivoId,
          pin_autorizacion: pinAutorizacion,
          reingresa_stock: reingresaStock,
          detalle: detalle || null,
        },
      })
      ordenes.value = ordenes.value.map((o) => (o.id === res.data.id ? res.data : o))
      void useCajaStore().cargarTurnoActivo()
      return res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error al cancelar la orden.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function validarPagoWhatsapp(
    ordenId: number,
    claveRastreo?: string,
    tiempoEstimadoMin?: number,
  ): Promise<OrdenDetalle> {
    if (!auth.token) throw new Error('Sesión no iniciada.')
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: OrdenDetalle }>(`/pos/ordenes/${ordenId}/validar-pago`, {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: {
          clave_rastreo: claveRastreo?.trim() || null,
          tiempo_estimado_min: tiempoEstimadoMin ?? null,
        },
      })
      ordenes.value = ordenes.value.map((o) => (o.id === res.data.id ? res.data : o))
      void useCajaStore().cargarTurnoActivo()
      return res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error al validar el pago.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function rechazarPagoWhatsapp(
    ordenId: number,
    motivoRechazo: string,
    cancelarOrden = false,
  ): Promise<OrdenDetalle> {
    if (!auth.token) throw new Error('Sesión no iniciada.')
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: OrdenDetalle }>(`/pos/ordenes/${ordenId}/rechazar-pago`, {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: {
          motivo_rechazo: motivoRechazo.trim(),
          cancelar_orden: cancelarOrden,
        },
      })
      ordenes.value = ordenes.value.map((o) => (o.id === res.data.id ? res.data : o))
      return res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error al rechazar el comprobante.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function actualizarEstadoOperativo(
    ordenId: number,
    estadoOperativo: EstadoOperativoOrden,
    repartidorUsuarioId?: number | null,
  ): Promise<OrdenDetalle> {
    if (!auth.token) throw new Error('Sesión no iniciada.')
    loading.value = true
    error.value = null
    try {
      const body: Record<string, unknown> = { estado_operativo: estadoOperativo }
      if (repartidorUsuarioId !== undefined && repartidorUsuarioId !== null) {
        body.repartidor_usuario_id = repartidorUsuarioId
      }
      const res = await apiFetch<{ data: OrdenDetalle }>(`/pos/ordenes/${ordenId}/estado-operativo`, {
        method: 'PATCH',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body,
      })
      ordenes.value = ordenes.value.map((o) => (o.id === res.data.id ? res.data : o))
      return res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'Error al actualizar el estado operativo.'
      throw err
    } finally {
      loading.value = false
    }
  }

  return {
    avisoPrecios,
    catalogos,
    carrito,
    canalVentaId,
    mesaId,
    referenciaCliente,
    descuentoMxn,
    cuponCodigo,
    cuponAplicado,
    cuponError,
    validandoCupon,
    notas,
    pinAutorizacion,
    requiereAutorizacion,
    ordenes,
    pendientes,
    pendientesCount,
    porRecapturar,
    descartarAvisoRecaptura,
    totalesCarrito,
    canalActual,
    loading,
    syncing,
    error,
    ultimaOrden,
    hidratarCatalogosPos,
    cargarPendientes,
    sincronizarCatalogosPos,
    agregarAlCarrito,
    actualizarCantidad,
    limpiarCarrito,
    aplicarCupon,
    quitarCupon,
    restaurarBorrador,
    enviarOrden,
    sincronizarPendientes,
    sincronizarAutomatico,
    descartarPendiente,
    cargarOrdenes,
    registrarPagos,
    cancelarOrden,
    validarPagoWhatsapp,
    rechazarPagoWhatsapp,
    actualizarEstadoOperativo,
  }
})
