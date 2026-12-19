import { apiFetchConditional } from './api'

export interface BusinessPublicConfig {
  nombre: string
  direccion: string
  telefono_display: string
}

export const DEFAULT_BUSINESS_CONFIG: BusinessPublicConfig = {
  nombre: 'Birriería El Muñeco',
  direccion: '',
  telefono_display: '',
}

const STORAGE_KEY = 'pos_birria_business_cfg_v1'
const ETAG_KEY = 'pos_birria_business_cfg_etag_v1'

export function loadBusinessConfig(): BusinessPublicConfig {
  if (typeof localStorage === 'undefined') {
    return { ...DEFAULT_BUSINESS_CONFIG }
  }
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    if (!raw) return { ...DEFAULT_BUSINESS_CONFIG }
    const parsed = JSON.parse(raw) as Partial<BusinessPublicConfig>
    return {
      nombre: typeof parsed.nombre === 'string' && parsed.nombre.trim() !== ''
        ? parsed.nombre.trim()
        : DEFAULT_BUSINESS_CONFIG.nombre,
      direccion: typeof parsed.direccion === 'string' ? parsed.direccion.trim() : '',
      telefono_display: typeof parsed.telefono_display === 'string' ? parsed.telefono_display.trim() : '',
    }
  } catch {
    return { ...DEFAULT_BUSINESS_CONFIG }
  }
}

export async function syncBusinessConfig(): Promise<BusinessPublicConfig> {
  const current = loadBusinessConfig()
  if (typeof navigator !== 'undefined' && !navigator.onLine) {
    return current
  }

  try {
    const prevEtag = typeof localStorage !== 'undefined' ? localStorage.getItem(ETAG_KEY) : null
    const res = await apiFetchConditional<{ data: Record<string, string> }>('/publico/configuracion', {
      ifNoneMatch: prevEtag,
    })

    if (res.etag && typeof localStorage !== 'undefined') {
      localStorage.setItem(ETAG_KEY, res.etag)
    }

    if (res.notModified || !res.data?.data) {
      return current
    }

    const map = res.data.data
    const next: BusinessPublicConfig = {
      nombre: map['negocio.nombre']?.trim() || DEFAULT_BUSINESS_CONFIG.nombre,
      direccion: map['negocio.direccion']?.trim() || '',
      telefono_display: map['negocio.telefono_display']?.trim() || '',
    }

    if (typeof localStorage !== 'undefined') {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(next))
    }

    return next
  } catch {
    return current
  }
}
