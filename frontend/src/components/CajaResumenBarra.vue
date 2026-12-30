<script setup lang="ts">
import { useCajaStore } from '../stores/caja'
import { useOrdenesStore } from '../stores/ordenes'

const caja = useCajaStore()
const ordenes = useOrdenesStore()
</script>

<template>
  <div
    v-if="caja.turnoActivo"
    data-testid="caja-resumen-barra"
    class="flex w-full flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-2xl border border-stone-800 bg-stone-900/90 px-4 py-2.5 text-xs"
  >
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5">
      <div class="flex items-center gap-1.5">
        <span class="text-stone-400">Ventas efectivo:</span>
        <span class="font-bold tabular-nums text-emerald-300">
          +${{ caja.turnoActivo.resumen.ventas_efectivo_mxn ?? '0.00' }}
        </span>
      </div>
      <div class="flex items-center gap-1.5">
        <span class="text-stone-400">Entradas:</span>
        <span class="font-bold tabular-nums text-emerald-400">
          +${{ caja.turnoActivo.resumen.total_entradas_mxn }}
        </span>
      </div>
      <div class="flex items-center gap-1.5">
        <span class="text-stone-400">Retiros:</span>
        <span class="font-bold tabular-nums text-amber-400">
          -${{ caja.turnoActivo.resumen.total_retiros_mxn }}
        </span>
      </div>
      <div class="flex items-center gap-1.5">
        <span class="text-birria-dorado">Efectivo esperado:</span>
        <span class="font-extrabold tabular-nums text-amber-100">
          ${{ caja.turnoActivo.resumen.efectivo_esperado_mxn }}
        </span>
      </div>
    </div>

    <span
      v-if="ordenes.pendientesCount > 0"
      data-testid="badge-pendientes-offline"
      class="inline-flex items-center rounded-full border border-amber-500/60 bg-amber-950/80 px-2.5 py-0.5 text-[11px] font-bold text-amber-200"
    >
      Pendientes offline ({{ ordenes.pendientesCount }})
    </span>
  </div>
</template>
