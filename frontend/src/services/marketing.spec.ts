import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  actualizarCampanaAdmin,
  emitirCuponManualAdmin,
  listarCampanasAdmin,
  listarCuponesAdmin,
  validarCuponPos,
} from './marketing'

describe('marketing service', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('valida un cupón en el POS codificando código y subtotal', async () => {
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            codigo: 'CLUB-AB12',
            estado: 'emitido',
            campana_id: 1,
            campana_nombre: 'Club Birriero',
            campana_tipo: 'BIENVENIDA_CLUB',
            producto_regalo_id: 19,
            producto_regalo_nombre: 'Agua Fresca 1/2 L',
            descuento_mxn: '25.00',
            consumo_minimo_mxn: '100.00',
            expira_en: null,
          },
        }),
        { status: 200, headers: { 'Content-Type': 'application/json' } },
      ),
    )

    const res = await validarCuponPos('tok', ' club-ab12 ', '120.00', 1)
    expect(res.codigo).toBe('CLUB-AB12')
    expect(res.descuento_mxn).toBe('25.00')
    expect(fetchMock).toHaveBeenCalledWith(
      expect.stringContaining('/pos/cupones/CLUB-AB12?subtotal_mxn=120.00'),
      expect.objectContaining({ method: 'GET' }),
    )
  })

  it('lista y actualiza campañas admin', async () => {
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: [{ id: 1, nombre: 'Club', activo: true }] }), {
          status: 200,
          headers: { 'Content-Type': 'application/json' },
        }),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: { id: 1, nombre: 'Club', activo: false } }), {
          status: 200,
          headers: { 'Content-Type': 'application/json' },
        }),
      )

    const campanas = await listarCampanasAdmin('tok')
    expect(campanas).toHaveLength(1)

    const actualizada = await actualizarCampanaAdmin('tok', 1, { activo: false })
    expect(actualizada.activo).toBe(false)
  })

  it('lista y emite cupones manuales admin', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: [{ id: 10, codigo: 'FB-9999', estado: 'emitido' }] }), {
          status: 200,
          headers: { 'Content-Type': 'application/json' },
        }),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: { id: 11, codigo: 'FB-1234', estado: 'emitido' } }), {
          status: 201,
          headers: { 'Content-Type': 'application/json' },
        }),
      )

    const cupones = await listarCuponesAdmin('tok')
    expect(cupones).toHaveLength(1)

    const creado = await emitirCuponManualAdmin('tok', 4, 14)
    expect(creado.codigo).toBe('FB-1234')
    expect(fetchMock).toHaveBeenLastCalledWith(
      expect.stringContaining('/admin/marketing/cupones'),
      expect.objectContaining({
        method: 'POST',
        body: JSON.stringify({ campana_id: 4, dias_vigencia: 14 }),
      }),
    )
  })
})
