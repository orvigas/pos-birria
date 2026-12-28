const ZONA_HORARIA_MX = 'America/Mexico_City'

export function fechaHoyMexicoCity(fecha: Date = new Date()): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: ZONA_HORARIA_MX }).format(fecha)
}

export function inicioMesMexicoCity(fecha: Date = new Date()): string {
  return `${fechaHoyMexicoCity(fecha).slice(0, 7)}-01`
}

export function restarDiasMexicoCity(dias: number, fecha: Date = new Date()): string {
  const [y, m, d] = fechaHoyMexicoCity(fecha).split('-').map(Number)
  const utcMidday = new Date(Date.UTC(y, m - 1, d - dias, 12, 0, 0))
  return fechaHoyMexicoCity(utcMidday)
}
