<template>
  <div class="flex-1 flex flex-col min-h-0 overflow-hidden select-none font-sans">
    <!-- Barra Minimalista de Controles -->
    <div class="px-2 sm:px-3 py-2 flex flex-wrap items-center justify-between gap-2 shrink-0">
      <div class="inline-flex p-0.5 rounded-[10px] bg-black/[0.05] text-[11px]">
        <button
          type="button"
          @click="modoVista = 'gantt'"
          class="px-3 py-1 rounded-[8px] transition-all cursor-pointer font-bold"
          :class="modoVista === 'gantt' ? 'bg-white text-[#1D1D1F] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
        >
          Línea de Tiempo
        </button>
        <button
          type="button"
          @click="modoVista = 'detalle'"
          class="px-3 py-1 rounded-[8px] transition-all cursor-pointer font-bold"
          :class="modoVista === 'detalle' ? 'bg-white text-[#1D1D1F] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
        >
          Paso a Paso
        </button>
      </div>

      <div class="flex items-center gap-1.5 text-[11px]">
        <button
          type="button"
          @click="filtroPuntualidad = 'todas'"
          class="px-2.5 py-1 rounded-lg font-semibold cursor-pointer transition-all"
          :class="filtroPuntualidad === 'todas' ? 'bg-[#1D1D1F] text-white' : 'bg-white text-[#6E6E73] border border-black/[0.06]'"
        >
          Todas ({{ rutas.length }})
        </button>
        <button
          type="button"
          @click="filtroPuntualidad = 'puntuales'"
          class="px-2.5 py-1 rounded-lg font-semibold cursor-pointer transition-all"
          :class="filtroPuntualidad === 'puntuales' ? 'bg-[#34C759] text-white' : 'bg-white text-[#1E6B37] border border-[#D1F2D9]'"
        >
          Puntuales ({{ totales.rutas_puntuales }})
        </button>
        <button
          type="button"
          @click="filtroPuntualidad = 'retraso'"
          class="px-2.5 py-1 rounded-lg font-semibold cursor-pointer transition-all"
          :class="filtroPuntualidad === 'retraso' ? 'bg-[#FF3B30] text-white' : 'bg-white text-[#C9342C] border border-[#FADCD5]'"
        >
          Atrasadas ({{ totales.rutas_retraso }})
        </button>
      </div>
    </div>

    <!-- Contenido Principal -->
    <main class="flex-1 flex flex-col min-h-0 px-2 sm:px-3 pb-2 overflow-hidden">
      <div v-if="cargando" class="flex-1 flex items-center justify-center bg-white rounded-[16px] border border-black/[0.06]">
        <div class="flex items-center gap-2 text-xs text-[#6E6E73] font-semibold">
          <span class="w-4 h-4 border-2 border-[#0071E3] border-t-transparent rounded-full animate-spin"></span>
          <span>Cargando horarios...</span>
        </div>
      </div>

      <div v-else-if="rutasFiltradas.length === 0" class="flex-1 flex items-center justify-center bg-white rounded-[16px] border border-black/[0.06] text-xs text-[#86868B] font-medium">
        Sin datos de horario para los filtros seleccionados.
      </div>

      <!-- VISTA 1: LÍNEA DE TIEMPO LIMPIA (07:00 a 16:00) -->
      <div v-else-if="modoVista === 'gantt'" class="flex-1 flex flex-col min-h-0 bg-white rounded-[16px] border border-black/[0.06] shadow-2xs overflow-hidden">
        <!-- Escala de Horas -->
        <div class="px-3 py-2 border-b border-black/[0.06] bg-[#FAFBFD] flex items-center text-[10px] font-bold text-[#86868B] shrink-0">
          <div class="w-48 sm:w-60 shrink-0 uppercase">Ruta / Vendedor</div>
          <div class="w-16 shrink-0 text-center uppercase">Inicio</div>
          <div class="flex-1 relative h-4">
            <span
              v-for="h in horasGuiaGantt"
              :key="h"
              class="absolute top-0 -translate-x-1/2 font-mono"
              :style="{ left: `${porcentajeTiempo(h)}%` }"
            >
              {{ h.slice(0, 5) }}
            </span>
          </div>
        </div>

        <!-- Filas por Ruta -->
        <div class="flex-1 overflow-y-auto custom-scroll divide-y divide-black/[0.04]">
          <div
            v-for="r in rutasFiltradas"
            :key="r.ruta"
            @click="verDetalleRuta(r)"
            class="px-3 py-2.5 flex items-center cursor-pointer transition-colors"
            :class="r.cumple ? 'hover:bg-black/[0.02]' : (r.primer_contacto ? 'bg-[#FDF0EF]/45 hover:bg-[#FDF0EF]/80' : 'hover:bg-black/[0.02]')"
          >
            <!-- Ruta / Vendedor -->
            <div class="w-48 sm:w-60 shrink-0 pr-2 min-w-0">
              <div class="font-bold text-[12px] text-[#1D1D1F] truncate">{{ r.ruta }}</div>
              <div class="text-[10px] text-[#6E6E73] truncate">{{ r.vendedor || 'Sin Asignar' }}</div>
            </div>

            <!-- Hora de Inicio -->
            <div class="w-16 shrink-0 text-center font-mono text-[12px] font-extrabold">
              <span
                v-if="r.primer_contacto"
                :class="r.cumple ? 'text-[#1E6B37]' : 'text-[#C9342C]'"
              >
                {{ r.primer_contacto.slice(0, 5) }}
              </span>
              <span v-else class="text-[#AEAEB2]">—</span>
            </div>

            <!-- Barra Cronológica -->
            <div class="flex-1 relative h-6 flex items-center">
              <!-- Línea límite 08:10 -->
              <div
                class="absolute top-0 bottom-0 border-l border-dashed border-[#FF3B30]/60 z-10 pointer-events-none"
                :style="{ left: `${porcentajeTiempo('08:10:00')}%` }"
                title="Límite 08:10"
              ></div>

              <!-- Riel base -->
              <div class="w-full h-1.5 rounded-full bg-black/[0.05] relative">
                <!-- Segmento activo inicio -> fin -->
                <div
                  v-if="r.primer_contacto && r.ultima_visita"
                  class="absolute top-0 bottom-0 rounded-full transition-all"
                  :class="r.cumple ? 'bg-[#34C759]/80' : 'bg-[#FF3B30]/75'"
                  :style="{
                    left: `${porcentajeTiempo(r.primer_contacto)}%`,
                    width: `${Math.max(1.2, porcentajeTiempo(r.ultima_visita) - porcentajeTiempo(r.primer_contacto))}%`
                  }"
                ></div>

                <!-- Puntos de paradas -->
                <span
                  v-for="(p, pIdx) in (r.paradas || [])"
                  :key="pIdx"
                  class="absolute top-1/2 -translate-y-1/2 -translate-x-1/2 w-2 h-2 rounded-full border border-white shadow-2xs"
                  :class="p.monto > 0 ? 'bg-[#1E6B37]' : 'bg-[#0071E3]'"
                  :style="{ left: `${porcentajeTiempo(p.hora)}%` }"
                  :title="`${(p.hora || '').slice(0, 5)} · ${p.cliente || 'PDV'}${p.monto > 0 ? ' · Bs ' + Number(p.monto).toFixed(0) : ''}`"
                ></span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- VISTA 2: PASO A PASO SIMPLIFICADO -->
      <div v-else class="flex-1 flex flex-col min-h-0 bg-white rounded-[16px] border border-black/[0.06] shadow-2xs overflow-hidden">
        <div class="px-3 py-2 border-b border-black/[0.06] bg-[#FAFBFD] flex items-center justify-between gap-2 shrink-0">
          <select
            v-model="rutaSeleccionadaDetalle"
            class="px-2.5 py-1 rounded-lg text-xs font-bold bg-white border border-black/[0.1] text-[#1D1D1F] focus:outline-none cursor-pointer"
          >
            <option v-for="r in rutasFiltradas" :key="r.ruta" :value="r.ruta">
              {{ r.ruta }} · {{ r.vendedor }} ({{ r.primer_contacto ? r.primer_contacto.slice(0, 5) : 'Sin inicio' }})
            </option>
          </select>

          <span v-if="rutaActual" class="text-[11px] font-mono font-bold text-[#6E6E73]">
            {{ (rutaActual.paradas || []).length }} registros
          </span>
        </div>

        <div v-if="rutaActual && (rutaActual.paradas || []).length > 0" class="flex-1 overflow-y-auto custom-scroll p-3 space-y-2">
          <div
            v-for="(p, idx) in rutaActual.paradas"
            :key="idx"
            class="px-3 py-2 rounded-xl border border-black/[0.06] flex items-center justify-between gap-3 bg-[#FAFBFD]/60"
          >
            <div class="flex items-center gap-3 min-w-0">
              <span class="font-mono text-xs font-extrabold text-[#1D1D1F] w-12 shrink-0">
                {{ (p.hora || '--:--').slice(0, 5) }}
              </span>
              <span
                class="w-2 h-2 rounded-full shrink-0"
                :class="p.monto > 0 ? 'bg-[#34C759]' : 'bg-[#0071E3]'"
              ></span>
              <span class="text-xs font-semibold text-[#1D1D1F] truncate">{{ p.cliente || 'Cliente' }}</span>
            </div>

            <div class="flex items-center gap-2 shrink-0">
              <span v-if="p.monto > 0" class="font-mono text-xs font-bold text-[#1E6B37]">
                Bs {{ Number(p.monto).toFixed(2) }}
              </span>
              <button
                v-if="p.foto_url"
                type="button"
                @click="$emit('abrir-foto', { foto_url: p.foto_url, cliente: p.cliente, hora: p.hora })"
                class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-[#0071E3]/10 text-[#0071E3] hover:bg-[#0071E3]/20 cursor-pointer"
              >
                Foto
              </button>
            </div>
          </div>
        </div>

        <div v-else class="flex-1 flex items-center justify-center p-8 text-xs text-[#86868B]">
          Esta ruta no registró visitas en la fecha seleccionada.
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
  rutas: { type: Array, default: () => [] }
})

defineEmits(['abrir-foto'])

const cargando = ref(false)
const modoVista = ref('gantt')
const filtroPuntualidad = ref('todas')
const rutaSeleccionadaDetalle = ref(null)

const horasGuiaGantt = [
  '08:00:00', '09:00:00', '10:00:00', '11:00:00',
  '12:00:00', '13:00:00', '14:00:00', '15:00:00', '16:00:00',
]

const totales = ref({
  total_rutas: 0,
  rutas_puntuales: 0,
  rutas_retraso: 0,
  rutas_sin_inicio: 0,
})

const rutas = ref([])

const rutasFiltradas = computed(() => {
  let list = rutas.value || []
  if (filtroPuntualidad.value === 'puntuales') {
    list = list.filter(r => r.cumple)
  } else if (filtroPuntualidad.value === 'retraso') {
    list = list.filter(r => !r.cumple && r.primer_contacto)
  }
  return list
})

const rutaActual = computed(() => {
  if (!rutaSeleccionadaDetalle.value && rutasFiltradas.value.length > 0) {
    return rutasFiltradas.value[0]
  }
  return rutas.value.find(r => r.ruta === rutaSeleccionadaDetalle.value) || rutasFiltradas.value[0] || null
})

function porcentajeTiempo(horaStr) {
  if (!horaStr) return 0
  const partes = horaStr.split(':')
  const segundos = parseInt(partes[0] || '0', 10) * 3600 + parseInt(partes[1] || '0', 10) * 60 + parseInt(partes[2] || '0', 10)
  const segInicio = 7 * 3600
  const segFin = 16 * 3600
  if (segundos <= segInicio) return 0
  if (segundos >= segFin) return 100
  return Math.min(100, Math.max(0, ((segundos - segInicio) / (segFin - segInicio)) * 100))
}

function verDetalleRuta(r) {
  rutaSeleccionadaDetalle.value = r.ruta
  modoVista.value = 'detalle'
}

async function cargarDatosHorario() {
  cargando.value = true
  try {
    const res = await axios.post(route('supervisor.preventas.pizarra-visual.horario-data'), {
      fecha: props.fecha,
      canales: props.canales,
      rutas: props.rutas,
      hora_limite: '08:10:00',
    })
    const d = res.data || {}
    totales.value = d.totales || totales.value
    rutas.value = d.rutas || []
    if (!rutaSeleccionadaDetalle.value && rutas.value.length > 0) {
      rutaSeleccionadaDetalle.value = rutas.value[0].ruta
    }
  } catch (err) {
    console.error('[HorarioVisual] Error cargando datos de horario:', err)
  } finally {
    cargando.value = false
  }
}

watch([() => props.fecha, () => props.canales, () => props.rutas], () => cargarDatosHorario(), { deep: true })
onMounted(() => cargarDatosHorario())
</script>

<style scoped>
.custom-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
.custom-scroll::-webkit-scrollbar-thumb { background: rgba(0, 0, 0, 0.12); border-radius: 4px; }
</style>
