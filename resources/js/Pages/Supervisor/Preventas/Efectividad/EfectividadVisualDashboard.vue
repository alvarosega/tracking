<template>
  <div class="flex-1 flex flex-col min-h-0 overflow-hidden font-sans select-none">
    <!-- Barra Minimalista de Controles -->
    <div class="px-2 sm:px-3 py-2 flex flex-wrap items-center justify-between gap-2 shrink-0">
      <div class="flex items-center gap-1.5 text-[11px]">
        <button
          type="button"
          @click="filtroEstado = 'todas'"
          class="px-2.5 py-1 rounded-lg font-semibold cursor-pointer transition-all"
          :class="filtroEstado === 'todas' ? 'bg-[#1D1D1F] text-white' : 'bg-white text-[#6E6E73] border border-black/[0.06]'"
        >
          Todas ({{ rutas.length }})
        </button>
        <button
          type="button"
          @click="filtroEstado = 'cumplen'"
          class="px-2.5 py-1 rounded-lg font-semibold cursor-pointer transition-all"
          :class="filtroEstado === 'cumplen' ? 'bg-[#34C759] text-white' : 'bg-white text-[#1E6B37] border border-[#D1F2D9]'"
        >
          Cumplen &ge; 80% ({{ totales.rutas_cumplen || 0 }})
        </button>
        <button
          type="button"
          @click="filtroEstado = 'deficit'"
          class="px-2.5 py-1 rounded-lg font-semibold cursor-pointer transition-all"
          :class="filtroEstado === 'deficit' ? 'bg-[#FF3B30] text-white' : 'bg-white text-[#C9342C] border border-[#FADCD5]'"
        >
          Déficit &lt; 80% ({{ totales.rutas_deficit || 0 }})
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
          <span>Cargando efectividad...</span>
        </div>
      </div>

      <div v-else-if="rutasFiltradas.length === 0" class="flex-1 flex items-center justify-center bg-white rounded-[16px] border border-black/[0.06] text-xs text-[#86868B] font-medium">
        No se encontraron rutas con los filtros aplicados.
      </div>

      <div v-else class="flex-1 flex flex-col min-h-0 bg-white rounded-[16px] border border-black/[0.06] shadow-2xs overflow-hidden">
        <div class="flex-1 overflow-y-auto custom-scroll divide-y divide-black/[0.04]">
          <div
            v-for="r in rutasFiltradas"
            :key="r.ruta"
            @click="abrirDetalleRuta(r)"
            class="px-3.5 py-2.5 cursor-pointer transition-colors"
            :class="r.cumple_umbral ? 'hover:bg-black/[0.02]' : 'bg-[#FDF0EF]/40 hover:bg-[#FDF0EF]/75'"
          >
            <div class="flex items-center justify-between gap-2 mb-1.5">
              <div class="flex items-center gap-2 min-w-0">
                <span class="font-extrabold text-[12.5px] text-[#1D1D1F] font-mono">{{ r.ruta }}</span>
                <span class="text-[11px] text-[#6E6E73] truncate">{{ r.vendedor }}</span>
              </div>

              <div class="flex items-center gap-2.5 shrink-0 font-mono text-[11.5px]">
                <span class="text-[#1D1D1F] font-bold">
                  {{ r.compradores_unicos ?? r.compradores ?? 0 }}
                  <span class="text-[#86868B] font-normal">/ {{ r.cartera_plan || 0 }} cli</span>
                </span>
                <span
                  class="px-2 py-0.5 rounded-md text-[10.5px] font-extrabold min-w-[52px] text-center"
                  :class="r.cumple_umbral ? 'bg-[#EBF9EF] text-[#1E6B37]' : 'bg-[#FDF0EF] text-[#C9342C]'"
                >
                  {{ Number(r.efectividad_pct || 0).toFixed(1) }}%
                </span>
              </div>
            </div>

            <!-- Barra Visual Efectividad con Umbral 80% -->
            <div class="relative h-2.5 w-full rounded-full bg-black/[0.06] overflow-hidden">
              <div
                class="h-full rounded-full transition-all duration-300"
                :class="r.cumple_umbral ? 'bg-[#34C759]' : (r.efectividad_pct >= 60 ? 'bg-[#FF9500]' : 'bg-[#FF3B30]')"
                :style="{ width: `${Math.min(100, Math.max(0, r.efectividad_pct || 0))}%` }"
              ></div>
              <div
                class="absolute top-0 bottom-0 border-l-2 border-[#1D1D1F]/70 pointer-events-none"
                style="left: 80%;"
                title="Meta 80%"
              ></div>
            </div>
          </div>
        </div>
      </div>
    </main>

    <!-- Modal Simple de Clientes de la Ruta -->
    <Teleport to="body">
      <div
        v-if="rutaSeleccionada"
        class="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-3"
        @click.self="rutaSeleccionada = null"
      >
        <div class="bg-white rounded-[16px] shadow-xl border border-black/[0.08] w-full max-w-lg max-h-[80vh] flex flex-col overflow-hidden">
          <div class="px-4 py-3 border-b border-black/[0.06] flex items-center justify-between">
            <div>
              <h4 class="text-sm font-extrabold text-[#1D1D1F]">{{ rutaSeleccionada.ruta }} · {{ rutaSeleccionada.vendedor }}</h4>
              <p class="text-[11px] text-[#6E6E73] font-mono">
                {{ rutaSeleccionada.compradores_unicos ?? rutaSeleccionada.compradores ?? 0 }} / {{ rutaSeleccionada.cartera_plan || 0 }} ({{ Number(rutaSeleccionada.efectividad_pct || 0).toFixed(1) }}%)
              </p>
            </div>
            <button
              type="button"
              @click="rutaSeleccionada = null"
              class="px-2.5 py-1 rounded-lg text-xs font-bold bg-black/[0.05] text-[#1D1D1F] hover:bg-black/[0.1] cursor-pointer"
            >
              Cerrar
            </button>
          </div>

          <div class="flex-1 overflow-y-auto custom-scroll divide-y divide-black/[0.04]">
            <div
              v-for="c in clientesRutaSeleccionada"
              :key="c.cliente_id || c.cliente"
              class="px-4 py-2 flex items-center justify-between gap-2 text-xs"
            >
              <span class="font-medium text-[#1D1D1F] truncate">{{ c.cliente }}</span>
              <span
                class="font-mono font-bold shrink-0"
                :class="c.monto > 0 ? 'text-[#1E6B37]' : 'text-[#C9342C]'"
              >
                {{ c.monto > 0 ? `Bs ${formatMoney(c.monto)}` : 'Sin compra' }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </Teleport>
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
const totales = ref({ rutas_cumplen: 0, rutas_deficit: 0 })
const rutas = ref([])
const clientesPorRuta = ref({})
const filtroEstado = ref('todas')
const busqueda = ref('')
const rutaSeleccionada = ref(null)

const rutasFiltradas = computed(() => {
  let list = [...(rutas.value || [])]
  if (filtroEstado.value === 'cumplen') {
    list = list.filter(r => r.cumple_umbral)
  } else if (filtroEstado.value === 'deficit') {
    list = list.filter(r => !r.cumple_umbral)
  }
  const q = busqueda.value.trim().toLowerCase()
  if (q !== '') {
    list = list.filter(r =>
      String(r.ruta || '').toLowerCase().includes(q) ||
      String(r.vendedor || '').toLowerCase().includes(q)
    )
  }
  return list.sort((a, b) => (a.efectividad_pct || 0) - (b.efectividad_pct || 0))
})

const clientesRutaSeleccionada = computed(() => {
  if (!rutaSeleccionada.value) return []
  return clientesPorRuta.value[rutaSeleccionada.value.ruta] || []
})

function abrirDetalleRuta(ruta) {
  rutaSeleccionada.value = ruta
}

function formatMoney(val) {
  if (val === null || val === undefined || isNaN(val)) return '0.00'
  return Number(val).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

async function cargarDatos() {
  cargando.value = true
  try {
    const res = await axios.post(route('supervisor.preventas.pizarra-visual.efectividad-data'), {
      fecha: props.fecha,
      canales: props.canales,
      rutas: props.rutas,
    })
    const d = res.data || {}
    totales.value = d.totales || {}
    rutas.value = d.rutas || []
    clientesPorRuta.value = d.clientes_detalle_por_ruta || {}
  } catch (error) {
    console.error('[EfectividadVisualDashboard] Error cargando datos:', error)
  } finally {
    cargando.value = false
  }
}

watch(() => [props.fecha, props.canales, props.rutas], () => cargarDatos(), { deep: true })
onMounted(() => cargarDatos())
</script>

<style scoped>
.custom-scroll::-webkit-scrollbar { width: 5px; height: 5px; }
.custom-scroll::-webkit-scrollbar-thumb { background: rgba(0, 0, 0, 0.12); border-radius: 9999px; }
</style>
