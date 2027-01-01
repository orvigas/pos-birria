export const API_BASE_URL =
  import.meta.env.VITE_API_BASE_URL ?? 'http://api.pos-birria.localhost/api/v1'

export interface ApiRequestOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'
  body?: unknown
  token?: string | null
  terminalId?: number | null
  ifNoneMatch?: string | null
  idempotencyKey?: string | null
  /** Aborta la petición pasado este tiempo. Sin valor, espera lo que decida el navegador. */
  timeoutMs?: number
}

/** Límite para las escrituras de dinero: cobrar, crear y sincronizar órdenes. */
export const TIMEOUT_COBRO_MS = 10_000

export interface ProblemDetails {
  type?: string
  title?: string
  status?: number
  detail?: string
  instance?: string
  error_code?: string
  correlation_id?: string | null
  errors?: Record<string, string[]>
  details?: Record<string, unknown>
  message?: string
}

export interface PaginatedResponse<T> {
  data: T[]
  links: {
    first: string | null
    last: string | null
    prev: string | null
    next: string | null
  }
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}

export interface CursorPaginatedResponse<T> {
  data: T[]
  links: {
    prev: string | null
    next: string | null
  }
  meta: {
    per_page: number
    next_cursor: string | null
    prev_cursor: string | null
  }
}

export interface ConditionalApiResponse<T> {
  notModified: boolean
  etag: string | null
  data: T | null
}

export class ApiError extends Error {
  public readonly errorCode: string | null
  public readonly correlationId: string | null
  public readonly errors: Record<string, string[]> | null
  public readonly details: Record<string, unknown> | null

  constructor(
    public readonly status: number,
    message: string,
    public readonly problem?: ProblemDetails | null,
  ) {
    super(message)
    this.errorCode = problem?.error_code ?? null
    this.correlationId = problem?.correlation_id ?? null
    this.errors = problem?.errors ?? null
    this.details = problem?.details ?? null
  }
}

/** Es un TypeError, como el fallo de red de fetch: el servidor pudo o no haber recibido la petición. */
export class ApiTimeoutError extends TypeError {
  constructor() {
    super('El servidor tardó demasiado en responder.')
    this.name = 'ApiTimeoutError'
  }
}

export function buildHeaders(options: ApiRequestOptions): Record<string, string> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Correlation-ID':
      typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
        ? crypto.randomUUID()
        : `pos-${Date.now()}`,
  }

  if (options.body !== undefined && !(options.body instanceof FormData)) {
    headers['Content-Type'] = 'application/json'
  }
  if (options.token) {
    headers.Authorization = `Bearer ${options.token}`
  }
  if (options.terminalId) {
    headers['X-Terminal-ID'] = String(options.terminalId)
  }
  if (options.ifNoneMatch) {
    headers['If-None-Match'] = options.ifNoneMatch
  }
  if (options.idempotencyKey) {
    headers['Idempotency-Key'] = options.idempotencyKey
  }

  return headers
}

export async function apiFetchConditional<T>(
  path: string,
  options: ApiRequestOptions = {},
): Promise<ConditionalApiResponse<T>> {
  if (!options.timeoutMs) return enviar<T>(path, options)

  const control = new AbortController()
  const reloj = setTimeout(() => control.abort(), options.timeoutMs)
  try {
    return await enviar<T>(path, options, control.signal)
  } catch (err) {
    throw control.signal.aborted ? new ApiTimeoutError() : err
  } finally {
    clearTimeout(reloj)
  }
}

let alRechazarSesion: ((token: string) => void) | null = null

/** Avisa cuando la API rechaza (401) una petición que viajó con token. */
export function onSesionRechazada(aviso: (token: string) => void): void {
  alRechazarSesion = aviso
}

async function enviar<T>(
  path: string,
  options: ApiRequestOptions,
  signal?: AbortSignal,
): Promise<ConditionalApiResponse<T>> {
  const response = await fetch(`${API_BASE_URL}${path}`, {
    method: options.method ?? 'GET',
    headers: buildHeaders(options),
    body:
      options.body === undefined
        ? undefined
        : options.body instanceof FormData
          ? options.body
          : JSON.stringify(options.body),
    signal,
  })

  const etag = response.headers.get('ETag')

  if (response.status === 304) {
    return { notModified: true, etag, data: null }
  }

  if (response.status === 204) {
    return { notModified: false, etag, data: null }
  }

  const parsed = (await response.json().catch(() => null)) as ProblemDetails | T | null
  // El catch anterior no debe convertir un cuerpo cortado por tiempo en una respuesta vacía
  if (signal?.aborted) throw new ApiTimeoutError()

  if (!response.ok) {
    if (response.status === 401 && options.token) alRechazarSesion?.(options.token)
    const problem = parsed as ProblemDetails | null
    const message = problem?.detail ?? problem?.message ?? problem?.title ?? `Error HTTP ${response.status}`
    throw new ApiError(response.status, message, problem)
  }

  return { notModified: false, etag, data: parsed as T }
}

export async function apiFetch<T>(path: string, options: ApiRequestOptions = {}): Promise<T> {
  const result = await apiFetchConditional<T>(path, options)
  return result.data as T
}
