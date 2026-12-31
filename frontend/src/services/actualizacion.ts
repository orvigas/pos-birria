import { watch } from 'vue'

/** Ejecuta `aplicar` una sola vez, en cuanto `hayVentaEnCurso` sea falso. */
export function aplicarAlQuedarLibre(hayVentaEnCurso: () => boolean, aplicar: () => void): void {
  if (!hayVentaEnCurso()) {
    aplicar()
    return
  }
  const parar = watch(hayVentaEnCurso, (ocupado) => {
    if (ocupado) return
    parar()
    aplicar()
  })
}
