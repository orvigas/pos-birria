import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useAuthStore } from './auth'
import { useSystemStore } from './system'
import {
  RESPUESTAS_RAPIDAS_HANDOFF,
  useWhatsappHandoffStore,
  type WhatsappConversacion,
  type WhatsappMensaje,
} from './whatsappHandoff'

function makeConv(overrides: Partial<WhatsappConversacion> = {}): WhatsappConversacion {
  return {
    id: 1,
    wa_id: '527351112233',
    nombre_perfil: 'Ana López',
    turno_caja_id: 10,
    orden_id: null,
    orden_folio: null,
    estado: 'abierta_handoff',
    motivo_handoff: 'queja_reclamo',
    prioridad: 2,
    resumen_contexto: 'Estado bot: inicio',
    asignado_a: null,
    ultimo_mensaje_entrante_en: '2026-05-10T11:00:00Z',
    ventana_24h_activa: true,
    ventana_24h_expira_en: '2026-05-11T11:00:00Z',
    wa_me_url: 'https://wa.me/527351112233',
    derivado_en: '2026-05-10T11:00:00Z',
    atendido_en: null,
    resuelto_en: null,
    ultimo_mensaje: {
      id: 100,
      direccion: 'entrante',
      tipo: 'text',
      contenido: 'Tengo una queja',
      creado_en: '2026-05-10T11:00:00Z',
    },
    ...overrides,
  }
}

function makeMsg(overrides: Partial<WhatsappMensaje> = {}): WhatsappMensaje {
  return {
    id: 100,
    conversacion_id: 1,
    direccion: 'entrante',
    tipo: 'text',
    wamid: 'wamid.1',
    usuario: null,
    contenido: 'Tengo una queja',
    creado_en: '2026-05-10T11:00:00Z',
    ...overrides,
  }
}

describe('whatsappHandoff store', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()

    const auth = useAuthStore()
    auth.token = 'tok-123'
    auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja 1', activa: true }
    auth.usuario = {
      id: 5,
      nombre: 'Cajero Test',
      email: 'cajero@test.local',
      activo: true,
      roles: ['cajero'],
      permisos: ['whatsapp.handoff.atender'],
    }
    const system = useSystemStore()
    system.isOnline = true
  })

  it('expone 4 respuestas rápidas, permisos y sincroniza contadores de alertas', () => {
    const store = useWhatsappHandoffStore()
    expect(RESPUESTAS_RAPIDAS_HANDOFF).toHaveLength(4)
    expect(store.puedeAtender).toBe(true)
    expect(store.conversacionActiva).toBeNull()
    expect(store.mensajesActivos).toEqual([])

    store.sincronizarResumenAlertas(3, 1)
    expect(store.handoffsPendientes).toBe(3)
    expect(store.handoffsUrgentes).toBe(1)

    store.sincronizarResumenAlertas(-2, -1)
    expect(store.handoffsPendientes).toBe(0)
    expect(store.handoffsUrgentes).toBe(0)
  })

  it('carga conversaciones activas y maneja modo offline o sin token', async () => {
    const store = useWhatsappHandoffStore()
    const system = useSystemStore()
    const auth = useAuthStore()

    // Sin token -> no hace fetch
    auth.token = null
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    await store.cargarConversaciones()
    expect(fetchSpy).not.toHaveBeenCalled()

    // Con token pero offline -> muestra aviso
    auth.token = 'tok-123'
    system.isOnline = false
    await store.cargarConversaciones('activas')
    expect(store.error).toContain('Sin conexión')

    // Online -> carga conversaciones y actualiza contadores
    system.isOnline = true
    const c1 = makeConv({ id: 1, prioridad: 2 })
    const c2 = makeConv({ id: 2, prioridad: 1, motivo_handoff: 'solicitud_cliente' })
    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ data: [c1, c2] }), { status: 200 }),
    )

    store.conversacionActivaId = 999
    await store.cargarConversaciones('activas')
    expect(store.conversaciones).toHaveLength(2)
    expect(store.handoffsPendientes).toBe(2)
    expect(store.handoffsUrgentes).toBe(1)
    expect(store.conversacionActivaId).toBe(1)
    expect(store.conversacionActiva?.id).toBe(1)

    // Error HTTP en carga
    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ detail: 'Error interno' }), { status: 500 }),
    )
    await store.cargarConversaciones('resueltas')
    expect(store.error).toBe('Error interno')
  })

  it('selecciona conversación, toma chat, envía respuesta y maneja ventana 24h expirada', async () => {
    const store = useWhatsappHandoffStore()
    const c1 = makeConv({ id: 1 })
    const m1 = makeMsg({ id: 100 })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')

    // Seleccionar conversación y cargar mensajes
    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ data: { conversacion: c1, mensajes: [m1] } }), { status: 200 }),
    )
    await store.seleccionarConversacion(1)
    expect(store.mensajesActivos).toHaveLength(1)
    expect(store.conversacionActiva?.id).toBe(1)

    // Error al cargar mensajes
    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ detail: 'No encontrado' }), { status: 404 }),
    )
    await store.seleccionarConversacion(1)
    expect(store.error).toBe('No encontrado')

    // Tomar conversación
    const c1Taken = makeConv({
      id: 1,
      estado: 'en_atencion',
      asignado_a: { id: 5, nombre: 'Cajero Test' },
    })
    fetchSpy
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: c1Taken }), { status: 200 }))
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: { conversacion: c1Taken, mensajes: [m1] } }), {
          status: 200,
        }),
      )
    expect(await store.tomarConversacion(1)).toBe(true)
    expect(store.conversacionActiva?.estado).toBe('en_atencion')

    // Enviar mensaje vacío -> false sin fetch
    expect(await store.enviarMensaje(1, '   ')).toBe(false)

    // Enviar mensaje exitoso (también prueba transición automática desde abierta_handoff)
    store.conversaciones[0]!.estado = 'abierta_handoff'
    const m2 = makeMsg({
      id: 101,
      direccion: 'saliente_humano',
      contenido: 'Con gusto te ayudo',
      usuario: { id: 5, nombre: 'Cajero Test' },
    })
    fetchSpy.mockResolvedValueOnce(new Response(JSON.stringify({ data: m2 }), { status: 201 }))
    expect(await store.enviarMensaje(1, 'Con gusto te ayudo')).toBe(true)
    expect(store.mensajesActivos).toHaveLength(2)
    expect(store.conversaciones[0]?.estado).toBe('en_atencion')

    // Enviar mensaje con 409 VENTANA_24H_EXPIRADA -> guarda ventanaExpiradaUrl
    fetchSpy.mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          error_code: 'VENTANA_24H_EXPIRADA',
          detail: 'Ventana de 24h expirada',
          details: { wa_me_url: 'https://wa.me/527351112233' },
        }),
        { status: 409 },
      ),
    )
    expect(await store.enviarMensaje(1, 'Seguimiento tardío')).toBe(false)
    expect(store.ventanaExpiradaUrl).toBe('https://wa.me/527351112233')
    expect(store.error).toBe('Ventana de 24h expirada')
  })

  it('resuelve conversación en filtro activas y resueltas y valida offline en acciones', async () => {
    const store = useWhatsappHandoffStore()
    const system = useSystemStore()
    const fetchSpy = vi.spyOn(globalThis, 'fetch')

    store.conversaciones = [makeConv({ id: 1, prioridad: 2 }), makeConv({ id: 2, prioridad: 1 })]
    store.conversacionActivaId = 1
    store.filtroEstado = 'activas'

    // Resolver en filtro activas remueve de la lista y actualiza contadores
    const c1Resolved = makeConv({ id: 1, estado: 'resuelta' })
    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ data: c1Resolved }), { status: 200 }),
    )
    expect(await store.resolverConversacion(1, true)).toBe(true)
    expect(store.conversaciones.map((c) => c.id)).toEqual([2])
    expect(store.handoffsPendientes).toBe(1)
    expect(store.handoffsUrgentes).toBe(0)
    expect(store.conversacionActivaId).toBe(2)

    // Resolver en filtro resueltas reemplaza en sitio
    store.filtroEstado = 'resueltas'
    const c2Resolved = makeConv({ id: 2, estado: 'resuelta' })
    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ data: c2Resolved }), { status: 200 }),
    )
    expect(await store.resolverConversacion(2, false)).toBe(true)
    expect(store.conversaciones[0]?.estado).toBe('resuelta')

    // Error al tomar y al resolver
    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ detail: 'Conflicto' }), { status: 409 }),
    )
    expect(await store.tomarConversacion(2)).toBe(false)
    expect(store.error).toBe('Conflicto')

    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ detail: 'Error al resolver' }), { status: 500 }),
    )
    expect(await store.resolverConversacion(2)).toBe(false)
    expect(store.error).toBe('Error al resolver')

    // Acciones bloqueadas offline
    system.isOnline = false
    await store.seleccionarConversacion(2)
    expect(await store.tomarConversacion(2)).toBe(false)
    expect(await store.enviarMensaje(2, 'Hola')).toBe(false)
    expect(await store.resolverConversacion(2)).toBe(false)
  })
})
