<template>
  <div class="flex-1 flex flex-col min-h-0 overflow-hidden font-sans select-none">
    <!-- Barra Minimalista de Controles -->
    <div class="px-2 sm:px-3 py-2 flex flex-wrap items-center justify-between gap-2 shrink-0">
      <div class="flex items-center gap-1.5 text-[11px]">
        <button
          type="button"
          @click="filtroEstado = 'todos'"
          class="px-2.5 py-1 rounded-lg font-semibold cursor-pointer transition-all"
          :class="filtroEstado === 'todos' ? 'bg-[#1D1D1F] text-white' : 'bg-white text-[#6E6E73] border border-black/[0.06]'"
        >
          Todas ({{ rutas.length }})
        </button>
        <button
          type="button"
          @click="filtroEstado = 'cumple'"
          class="px-2.5 py-1 rounded-lg font-semibold cursor-pointer transition-all"
          :class="filtroEstado === 'cumple' ? 'bg-[#34C759] text-white' : 'bg-white text-[#1E6B37] border border-[#D1F2D9]'"
        >
          Cumplen ({{ totales.rutas_cumplen || 0 }})
        </button>
        <button
          type="button"
          @click="filtroEstado = 'deficit'"
          class="px-2.5 py-1 rounded-lg font-semibold cursor-pointer transition-all"
          :class="filtroEstado === 'deficit' ? 'bg-[#FF3B30] text-white' : 'bg-white text-[#C9342C] border border-[#FADCD5]'"
        >
          Déficit ({{ totales.rutas_deficit || 0 }})
        </button>
      </div>

      <input
        v-model="busqueda"
        type="text"
        placeholder="Buscar ruta o vendedor..."
        class="w-44 sm:w-56 px-2.5 py-1 rounded-lg text-[11px] bg-white border border-black/[0.1] focus:outline-none focus:border-[#0071E3]"
      />
    </div>

    <!-- Lista Visual Principal (Ancho Completo) -->
    <main class="flex-1 flex flex-col min-h-0 px-2 sm:px-3 pb-2 overflow-hidden">
      <div v-if="cargando" class="flex-1 flex items-center justify-center bg-white rounded-[16px] border border-black/[0.06]">
        <div class="flex items-center gap-2 text-xs text-[#6E6E73] font-semibold">
          <span class="w-4 h-4 border-2 border-[#0071E3] border-t-transparent rounded-full animate-spin"></span>
          <span>Cargando metas...</span>
        </div>
      </div>

      <div v-else-if="rutasFiltradas.length === 0" class="flex-1 flex items-center justify-center bg-white rounded-[16px] border border-black/[0.06] text-xs text-[#86868B] font-medium">
        No se encontraron rutas con los filtros seleccionados.
      </div>

      <div v-else class="flex-1 flex flex-col min-h-0 bg-white rounded-[16px] border border-black/[0.06] shadow-2xs overflow-hidden">
        <div class="flex-1 overflow-y-auto custom-scroll divide-y divide-black/[0.04]">
          <div
            v-for="r in rutasFiltradas"
            :key="r.ruta"
            class="px-3.5 py-2.5 transition-colors"
            :class="r.cumple ? 'hover:bg-black/[0.02]' : 'bg-[#FDF0EF]/40 hover:bg-[#FDF0EF]/75'"
          >
            <div class="flex items-center justify-between gap-2 mb-1.5">
              <div class="flex items-center gap-2 min-w-0">
                <span class="font-extrabold text-[12.5px] text-[#1D1D1F] font-mono">{{ r.ruta }}</span>
                <span class="text-[11px] text-[#6E6E73] truncate">{{ r.vendedor }}</span>
              </div>

              <div class="flex items-center gap-2.5 shrink-0 font-mono text-[11.5px]">
                <span class="text-[#1D1D1F] font-bold">
                  Bs {{ formatMoney(r.venta_hoy) }}
                  <span class="text-[#86868B] font-normal">/ {{ formatMoney(r.cuota_diaria) }}</span>
                </span>
                <span
                  class="px-2 py-0.5 rounded-md text-[10.5px] font-extrabold min-w-[52px] text-center"
                  :class="r.cumple ? 'bg-[#EBF9EF] text-[#1E6B37]' : 'bg-[#FDF0EF] text-[#C9342C]'"
                >
                  {{ Number(r.alcance_pct || 0).toFixed(1) }}%
                </span>
              </div>
            </div>

            <!-- Barra Visual Venta vs Meta Día (línea meta al 75%) -->
            <div class="relative h-2.5 w-full rounded-full bg-black/[0.06] overflow-hidden">
              <div
                class="h-full rounded-full transition-all duration-300"
                :class="obtenerColorBarra(r.alcance_pct)"
                :style="{ width: `${calcularAnchoBarra(r.alcance_pct)}%` }"
              ></div>
              <div
                class="absolute top-0 bottom-0 border-l-2 border-[#1D1D1F]/70 pointer-events-none"
                style="left: 75%;"
                title="100% Meta Día"
              ></div>
            </div>
          </div>
        </div>
      </div>
    </main>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import axios from 'axios'

const props = defineProps({
  fecha: { type: String, default: '' },
  canales: { type: Array, default: () => [] },
  rutas: { type: Array, default: () => [] },
})

const cargando = ref(false)
const filtroEstado = ref('todos')
const busqueda = ref('')
const totales = ref({ rutas_cumplen: 0, rutas_deficit: 0 })
const rutas = ref([])

const rutasFiltradas = computed(() => {
  let list = [...(rutas.value || [])]
  if (filtroEstado.value === 'cumple') {
    list = list.filter(r => r.cumple)
  } else if (filtroEstado.value === 'deficit') {
    list = list.filter(r => !r.cumple)
  }
  const q = busqueda.value.trim().toLowerCase()
  if (q !== '') {
    list = list.filter(r =>
      String(r.ruta || '').toLowerCase().includes(q) ||
      String(r.vendedor || '').toLowerCase().includes(q)
    )
  }
  return list.sort((a, b) => (b.alcance_pct || 0) - (a.alcance_pct || 0))
})

async function cargarDatos() {
  cargando.value = true
  try {
    const res = await axios.post('/supervisor/preventas/pizarra-visual/objetivo-data', {
      fecha: props.fecha,
      canales: props.canales,
      rutas: props.rutas,
    })
    const d = res.data || {}
    totales.value = d.totales || {}
    rutas.value = d.rutas || []
  } catch (err) {
    console.error('Error cargando datos de Objetivo Diario:', err)
  } finally {
    cargando.value = false
  }
}

function formatMoney(amount) {
  if (amount === null || amount === undefined || isNaN(amount)) return '0.00'
  return Number(amount).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

function calcularAnchoBarra(alcancePct) {
  if (!alcancePct || alcancePct <= 0) return 0
  return Math.min(100, Math.max(1.5, (alcancePct / 100) * 75))
}

function obtenerColorBarra(alcancePct) {
  if (alcancePct >= 100) return 'bg-[#34C759]'
  if (alcancePct >= 70) return 'bg-[#0071E3]'
  if (alcancePct >= 40) return 'bg-[#FF9500]'
  return 'bg-[#FF3B30]'
}

watch(() => [props.fecha, props.canales, props.rutas], () => cargarDatos(), { deep: true })
onMounted(() => cargarDatos())
</script>

<style scoped>
.custom-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
.custom-scroll::-webkit-scrollbar-thumb { background: rgba(0, 0, 0, 0.12); border-radius: 9999px; }
</style>
